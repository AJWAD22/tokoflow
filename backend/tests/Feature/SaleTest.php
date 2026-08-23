<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_sale(): void
    {
        [$owner, $business] = $this->createOwner();
        Sanctum::actingAs($owner);

        $this->postJson('/api/sales')
            ->assertCreated()
            ->assertJsonPath('data.sale.status', 'draft')
            ->assertJsonPath('data.sale.payment_status', 'unpaid');

        $this->assertDatabaseHas('sales', [
            'business_id' => $business->id,
            'invoice_number' => 'INV-'.now()->format('Ymd').'-0001',
        ]);
    }

    public function test_product_can_be_added_with_snapshot(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSale();

        $this->postJson("/api/sales/{$sale->id}/items", [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertCreated()
            ->assertJsonPath('data.sale.items.0.name', 'Air Mineral')
            ->assertJsonPath('data.sale.items.0.sku', 'AM-001')
            ->assertJsonPath('data.sale.items.0.line_total', '6000.00');
    }

    public function test_manual_item_can_be_added_without_product(): void
    {
        [$owner] = $this->createOwner();
        Sanctum::actingAs($owner);
        $sale = $this->createSale();

        $this->postJson("/api/sales/{$sale->id}/items", [
            'name' => 'Plastik',
            'quantity' => 2,
            'unit_price' => 1000,
            'note' => 'Ukuran besar',
        ])->assertCreated()
            ->assertJsonPath('data.sale.items.0.item_type', 'manual')
            ->assertJsonPath('data.sale.items.0.product_id', null)
            ->assertJsonPath('data.sale.grand_total', '2000.00');
    }

    public function test_item_quantity_can_be_updated(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSale();
        $response = $this->postJson("/api/sales/{$sale->id}/items", [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertCreated();
        $itemId = $response->json('data.sale.items.0.id');

        $this->putJson("/api/sales/{$sale->id}/items/{$itemId}", [
            'quantity' => 3,
        ])->assertOk()
            ->assertJsonPath('data.sale.items.0.quantity', '3.000')
            ->assertJsonPath('data.sale.grand_total', '9000.00');
    }

    public function test_changing_price_requires_permission_for_employee(): void
    {
        [, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        $role = $this->createRole($business, ['sales.create']);
        $employee = $this->createEmployee($business, $role);
        Sanctum::actingAs($employee);
        $sale = $this->createSale();
        $response = $this->postJson("/api/sales/{$sale->id}/items", [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertCreated();
        $itemId = $response->json('data.sale.items.0.id');

        $this->putJson("/api/sales/{$sale->id}/items/{$itemId}", [
            'unit_price' => 2500,
        ])->assertUnprocessable()->assertJsonValidationErrors('unit_price');
    }

    public function test_sale_can_be_held_without_changing_stock(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSaleWithProduct($product, 2);

        $this->postJson("/api/sales/{$sale->id}/hold")
            ->assertOk()
            ->assertJsonPath('data.sale.status', 'held');

        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 10]);
    }

    public function test_cash_checkout_records_payment_and_change(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSaleWithProduct($product, 2);

        $this->checkout($sale, 10000)
            ->assertJsonPath('data.sale.status', 'completed')
            ->assertJsonPath('data.sale.paid_amount', '10000.00')
            ->assertJsonPath('data.sale.change_amount', '4000.00')
            ->assertJsonPath('data.sale.payments.0.method', 'cash');
    }

    public function test_checkout_reduces_inventory(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSaleWithProduct($product, 2);

        $this->checkout($sale, 6000);

        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 8]);
    }

    public function test_checkout_creates_sale_stock_movement(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSaleWithProduct($product, 2);

        $this->checkout($sale, 6000);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'user_id' => $owner->id,
            'type' => 'sale',
            'quantity' => -2,
            'quantity_before' => 10,
            'quantity_after' => 8,
            'reference_type' => 'sale',
            'reference_id' => $sale->id,
        ]);
    }

    public function test_checkout_revalidates_stock_and_rolls_back(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSaleWithProduct($product, 8);
        $product->inventory()->update(['quantity' => 5]);

        $this->checkout($sale, 24000)->assertUnprocessable();

        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'status' => 'draft']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 5]);
    }

    public function test_cancelled_draft_does_not_change_stock(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSaleWithProduct($product, 2);

        $this->postJson("/api/sales/{$sale->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.sale.status', 'cancelled');

        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 10]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_completed_sale_cannot_be_checked_out_twice(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $sale = $this->createSaleWithProduct($product, 2);
        $this->checkout($sale, 6000);

        $this->checkout($sale, 6000)->assertUnprocessable();

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 8]);
    }

    public function test_sales_are_isolated_by_business(): void
    {
        [$ownerA] = $this->createOwner('a@example.com', 'Toko A');
        [$ownerB] = $this->createOwner('b@example.com', 'Toko B');
        Sanctum::actingAs($ownerB);
        $saleB = $this->createSale();
        Sanctum::actingAs($ownerA);

        $this->getJson("/api/sales/{$saleB->id}")->assertNotFound();
        $this->postJson("/api/sales/{$saleB->id}/items", [
            'name' => 'Lintas bisnis',
            'quantity' => 1,
            'unit_price' => 1000,
        ])->assertNotFound();
    }

    public function test_employee_sales_permissions_are_enforced(): void
    {
        [, $business] = $this->createOwner();
        $role = $this->createRole($business, ['sales.create']);
        $employee = $this->createEmployee($business, $role);
        Sanctum::actingAs($employee);

        $this->postJson('/api/sales')->assertCreated();
        $this->getJson('/api/sales')->assertForbidden();
        $sale = Sale::query()->firstOrFail();
        $this->postJson("/api/sales/{$sale->id}/hold")->assertForbidden();
    }

    private function createOwner(
        string $email = 'owner@example.com',
        string $businessName = 'Toko Satu',
    ): array {
        $owner = User::factory()->create(['email' => $email]);
        $business = $owner->business()->create(['name' => $businessName]);

        return [$owner, $business];
    }

    private function createProduct(Business $business): Product
    {
        $product = $business->products()->create([
            'name' => 'Air Mineral',
            'sku' => 'AM-001',
            'barcode' => '899000000001',
            'type' => 'product',
            'cost_price' => 2000,
            'selling_price' => 3000,
            'track_stock' => true,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);
        $product->inventory()->create([
            'business_id' => $business->id,
            'quantity' => 10,
        ]);

        return $product;
    }

    private function createSale(): Sale
    {
        $response = $this->postJson('/api/sales')->assertCreated();

        return Sale::query()->findOrFail($response->json('data.sale.id'));
    }

    private function createSaleWithProduct(Product $product, int|float|string $quantity): Sale
    {
        $sale = $this->createSale();
        $this->postJson("/api/sales/{$sale->id}/items", [
            'product_id' => $product->id,
            'quantity' => $quantity,
        ])->assertCreated();

        return $sale;
    }

    private function checkout(Sale $sale, int|float|string $amount)
    {
        return $this->postJson("/api/sales/{$sale->id}/checkout", [
            'payments' => [[
                'method' => 'cash',
                'amount' => $amount,
            ]],
        ]);
    }

    private function createRole(Business $business, array $permissions): Role
    {
        $role = $business->roles()->create(['name' => 'Kasir']);
        $role->permissions()->createMany(
            collect($permissions)->map(
                fn (string $permission): array => ['permission' => $permission],
            )->all(),
        );

        return $role;
    }

    private function createEmployee(Business $business, Role $role): User
    {
        $employee = User::factory()->create();
        $business->memberships()->create([
            'user_id' => $employee->id,
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        return $employee;
    }
}
