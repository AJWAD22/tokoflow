<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StageSevenTest extends TestCase
{
    use RefreshDatabase;

    public function test_item_amount_discount(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale, $item] = $this->saleItem($this->product($business), 2);
        $this->putJson("/api/sales/{$sale->id}/items/{$item}", [
            'discount_type' => 'amount', 'discount_value' => 1000,
        ])->assertOk()->assertJsonPath('data.sale.items.0.discount_amount', '1000.00')
            ->assertJsonPath('data.sale.items.0.line_total', '5000.00');
    }

    public function test_item_percent_discount(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale, $item] = $this->saleItem($this->product($business), 2);
        $this->putJson("/api/sales/{$sale->id}/items/{$item}", [
            'discount_type' => 'percent', 'discount_value' => 10,
        ])->assertOk()->assertJsonPath('data.sale.items.0.discount_amount', '600.00')
            ->assertJsonPath('data.sale.items.0.line_total', '5400.00');
    }

    public function test_transaction_discount(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale] = $this->saleItem($this->product($business), 2);
        $this->putJson("/api/sales/{$sale->id}/discount", [
            'discount_type' => 'percent', 'discount_value' => 10,
        ])->assertOk()->assertJsonPath('data.sale.discount_total', '600.00')
            ->assertJsonPath('data.sale.grand_total', '5400.00');
    }

    public function test_discount_permission_is_enforced(): void
    {
        [, $business] = $this->owner();
        $employee = $this->employee($business, ['sales.create']);
        Sanctum::actingAs($employee);
        [$sale, $item] = $this->saleItem($this->product($business));
        $this->putJson("/api/sales/{$sale->id}/items/{$item}", [
            'discount_type' => 'amount', 'discount_value' => 100,
        ])->assertUnprocessable();
        $this->putJson("/api/sales/{$sale->id}/discount", [
            'discount_type' => 'amount', 'discount_value' => 100,
        ])->assertForbidden();
    }

    public function test_bonus_item_is_distinct(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $product = $this->product($business);
        $sale = $this->sale();
        $this->postJson("/api/sales/{$sale->id}/bonus", [
            'product_id' => $product->id, 'quantity' => 1,
        ])->assertCreated()->assertJsonPath('data.sale.items.0.item_type', 'bonus')
            ->assertJsonPath('data.sale.items.0.line_total', '0.00');
    }

    public function test_bonus_reduces_inventory_on_checkout(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $product = $this->product($business);
        [$sale] = $this->saleItem($product);
        $this->postJson("/api/sales/{$sale->id}/bonus", ['product_id' => $product->id, 'quantity' => 2])->assertCreated();
        $this->checkout($sale, 3000)->assertOk();
        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 97]);
    }

    public function test_item_discount_promotion(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $product = $this->product($business);
        [$sale] = $this->saleItem($product, 2);
        $this->promotion($business, ['type' => 'item_discount', 'product_id' => $product->id, 'discount_type' => 'percent', 'discount_value' => 10]);
        $this->postJson("/api/sales/{$sale->id}/apply-promotions")
            ->assertOk()->assertJsonPath('data.sale.items.0.discount_amount', '600.00');
    }

    public function test_transaction_discount_promotion(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale] = $this->saleItem($this->product($business), 2);
        $this->promotion($business, ['type' => 'transaction_discount', 'discount_type' => 'amount', 'discount_value' => 1000, 'minimum_total' => 5000]);
        $this->postJson("/api/sales/{$sale->id}/apply-promotions")
            ->assertOk()->assertJsonPath('data.sale.grand_total', '5000.00');
    }

    public function test_buy_x_get_y_promotion(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $buy = $this->product($business);
        $bonus = $this->product($business, 'Bonus', 'B-1');
        [$sale] = $this->saleItem($buy, 4);
        $this->promotion($business, ['type' => 'buy_x_get_y', 'product_id' => $buy->id, 'buy_quantity' => 2, 'bonus_product_id' => $bonus->id, 'bonus_quantity' => 1]);
        $this->postJson("/api/sales/{$sale->id}/apply-promotions")
            ->assertOk()->assertJsonPath('data.sale.items.1.item_type', 'bonus')
            ->assertJsonPath('data.sale.items.1.quantity', '2.000');
    }

    public function test_partial_return_calculates_refund(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale, $item] = $this->completed($this->product($business), 2, 6000);
        $this->returnSale($sale, $item, 1, false)->assertCreated()
            ->assertJsonPath('data.return.total_refund', '3000.00');
    }

    public function test_full_return_calculates_full_refund(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale, $item] = $this->completed($this->product($business), 2, 6000);
        $this->returnSale($sale, $item, 2, false)->assertCreated()
            ->assertJsonPath('data.return.total_refund', '6000.00');
    }

    public function test_return_cannot_exceed_sold_quantity(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale, $item] = $this->completed($this->product($business), 2, 6000);
        $this->returnSale($sale, $item, 2, false)->assertCreated();
        $this->returnSale($sale, $item, 1, false)->assertUnprocessable();
    }

    public function test_restock_return_increases_inventory(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $product = $this->product($business);
        [$sale, $item] = $this->completed($product, 2, 6000);
        $this->returnSale($sale, $item, 1, true)->assertCreated();
        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 99]);
        $this->assertDatabaseHas('stock_movements', ['type' => 'return', 'reference_type' => 'return']);
    }

    public function test_bonus_refund_is_zero(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $product = $this->product($business);
        [$sale] = $this->saleItem($product);
        $response = $this->postJson("/api/sales/{$sale->id}/bonus", ['product_id' => $product->id, 'quantity' => 1])->assertCreated();
        $bonusId = collect($response->json('data.sale.items'))->firstWhere('item_type', 'bonus')['id'];
        $this->checkout($sale, 3000)->assertOk();
        $this->returnSale($sale, $bonusId, 1, true)->assertCreated()
            ->assertJsonPath('data.return.total_refund', '0.00');
    }

    public function test_void_restores_stock(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $product = $this->product($business);
        [$sale] = $this->completed($product, 2, 6000);
        $this->postJson("/api/sales/{$sale->id}/void", ['reason' => 'Salah input'])
            ->assertOk()->assertJsonPath('data.sale.status', 'voided');
        $this->assertDatabaseHas('inventories', ['product_id' => $product->id, 'quantity' => 100]);
        $this->assertDatabaseHas('stock_movements', ['type' => 'void', 'reference_id' => $sale->id]);
    }

    public function test_void_cannot_be_performed_twice(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale] = $this->completed($this->product($business), 1, 3000);
        $this->postJson("/api/sales/{$sale->id}/void", ['reason' => 'Salah'])->assertOk();
        $this->postJson("/api/sales/{$sale->id}/void", ['reason' => 'Lagi'])->assertUnprocessable();
    }

    public function test_total_refund_never_exceeds_sale_grand_total(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        [$sale, $item] = $this->saleItem($this->product($business), 3);
        $this->putJson("/api/sales/{$sale->id}/discount", ['discount_type' => 'amount', 'discount_value' => 1000])->assertOk();
        $this->checkout($sale, 8000)->assertOk();
        $this->returnSale($sale, $item, 1, false)->assertCreated();
        $this->returnSale($sale, $item, 2, false)->assertCreated();
        $this->assertLessThanOrEqual(8000, (float) $sale->returns()->sum('total_refund'));
    }

    public function test_expense_crud(): void
    {
        [$owner] = $this->owner();
        Sanctum::actingAs($owner);
        $category = $this->postJson('/api/expense-categories', ['name' => 'Listrik'])->assertCreated()->json('data.category.id');
        $expense = $this->postJson('/api/expenses', ['expense_category_id' => $category, 'amount' => 100000, 'description' => 'Token', 'expense_date' => '2026-08-23'])->assertCreated()->json('data.expense.id');
        $this->getJson('/api/expenses')->assertOk()->assertJsonCount(1, 'data.expenses');
        $this->putJson("/api/expenses/{$expense}", ['expense_category_id' => $category, 'amount' => 120000, 'description' => 'Token listrik', 'expense_date' => '2026-08-23'])->assertOk();
        $this->deleteJson("/api/expenses/{$expense}")->assertOk();
        $this->assertDatabaseMissing('expenses', ['id' => $expense]);
    }

    public function test_stage_seven_data_is_isolated_by_business(): void
    {
        [$ownerA] = $this->owner('a@example.com', 'A');
        [, $businessB] = $this->owner('b@example.com', 'B');
        $expense = $businessB->expenses()->create(['user_id' => $businessB->owner_id, 'amount' => 100, 'description' => 'B', 'expense_date' => '2026-08-23']);
        Sanctum::actingAs($ownerA);
        $this->getJson("/api/expenses/{$expense->id}")->assertNotFound();
        $this->putJson("/api/expenses/{$expense->id}", ['amount' => 200, 'description' => 'X', 'expense_date' => '2026-08-23'])->assertNotFound();
    }

    public function test_employee_permissions_are_enforced(): void
    {
        [, $business] = $this->owner();
        $employee = $this->employee($business, ['expenses.view']);
        Sanctum::actingAs($employee);
        $this->getJson('/api/expenses')->assertOk();
        $this->postJson('/api/expenses', ['amount' => 100, 'description' => 'No', 'expense_date' => '2026-08-23'])->assertForbidden();
        $this->getJson('/api/promotions')->assertForbidden();
    }

    private function owner(string $email = 'owner@example.com', string $name = 'Toko'): array
    {
        $owner = User::factory()->create(['email' => $email]);

        return [$owner, $owner->business()->create(['name' => $name])];
    }

    private function product(Business $business, string $name = 'Air', string $sku = 'A-1'): Product
    {
        $product = $business->products()->create(['name' => $name, 'sku' => $sku, 'type' => 'product', 'cost_price' => 2000, 'selling_price' => 3000, 'track_stock' => true, 'is_active' => true]);
        $product->inventory()->create(['business_id' => $business->id, 'quantity' => 100]);

        return $product;
    }

    private function sale(): Sale
    {
        $id = $this->postJson('/api/sales')->assertCreated()->json('data.sale.id');

        return Sale::findOrFail($id);
    }

    private function saleItem(Product $product, mixed $quantity = 1): array
    {
        $sale = $this->sale();
        $response = $this->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => $quantity])->assertCreated();

        return [$sale, $response->json('data.sale.items.0.id')];
    }

    private function completed(Product $product, mixed $quantity, mixed $paid): array
    {
        [$sale, $item] = $this->saleItem($product, $quantity);
        $this->checkout($sale, $paid)->assertOk();

        return [$sale, $item];
    }

    private function checkout(Sale $sale, mixed $paid)
    {
        return $this->postJson("/api/sales/{$sale->id}/checkout", ['payments' => [['method' => 'cash', 'amount' => $paid]]]);
    }

    private function returnSale(Sale $sale, int $item, mixed $quantity, bool $restock)
    {
        return $this->postJson("/api/sales/{$sale->id}/returns", ['refund_method' => 'cash', 'reason' => 'Retur', 'items' => [['sale_item_id' => $item, 'quantity' => $quantity, 'restock' => $restock]]]);
    }

    private function promotion(Business $business, array $data): Promotion
    {
        return $business->promotions()->create(array_merge(['name' => 'Promo', 'is_active' => true], $data));
    }

    private function employee(Business $business, array $permissions): User
    {
        $role = $business->roles()->create(['name' => 'Pegawai '.uniqid()]);
        $role->permissions()->createMany(collect($permissions)->map(fn ($permission) => ['permission' => $permission])->all());
        $employee = User::factory()->create();
        $business->memberships()->create(['user_id' => $employee->id, 'role_id' => $role->id, 'is_active' => true]);

        return $employee;
    }
}
