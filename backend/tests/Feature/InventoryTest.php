<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_product_stock_is_zero(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);

        $this->getJson("/api/inventory/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.inventory.quantity', '0.000');

        $this->assertDatabaseHas('inventories', [
            'product_id' => $product->id,
            'quantity' => 0,
        ]);
    }

    public function test_stock_in_increases_inventory(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);

        $this->postJson("/api/inventory/{$product->id}/stock-in", [
            'quantity' => 20,
            'note' => 'Barang datang',
        ])->assertOk()->assertJsonPath('data.inventory.quantity', '20.000');
    }

    public function test_stock_out_decreases_inventory(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $this->stockIn($product, 10);

        $this->postJson("/api/inventory/{$product->id}/stock-out", [
            'quantity' => 3,
        ])->assertOk()->assertJsonPath('data.inventory.quantity', '7.000');
    }

    public function test_stock_out_exceeding_available_stock_is_rejected(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $this->stockIn($product, 2);

        $this->postJson("/api/inventory/{$product->id}/stock-out", [
            'quantity' => 3,
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        $this->assertDatabaseHas('inventories', [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
    }

    public function test_damaged_stock_decreases_inventory(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $this->stockIn($product, 10);

        $this->postJson("/api/inventory/{$product->id}/damaged", [
            'quantity' => 2,
            'note' => 'Kemasan rusak',
        ])->assertOk()->assertJsonPath('data.movement.type', 'damaged')
            ->assertJsonPath('data.inventory.quantity', '8.000');
    }

    public function test_lost_stock_decreases_inventory(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $this->stockIn($product, 10);

        $this->postJson("/api/inventory/{$product->id}/lost", [
            'quantity' => 1,
            'note' => 'Tidak ditemukan',
        ])->assertOk()->assertJsonPath('data.movement.type', 'lost')
            ->assertJsonPath('data.inventory.quantity', '9.000');
    }

    public function test_adjustment_sets_the_final_stock(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $this->stockIn($product, 20);

        $this->postJson("/api/inventory/{$product->id}/adjust", [
            'quantity' => 25,
            'note' => 'Koreksi',
        ])->assertOk()->assertJsonPath('data.movement.quantity', '5.000')
            ->assertJsonPath('data.inventory.quantity', '25.000');
    }

    public function test_opname_sets_stock_to_the_physical_quantity(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $this->stockIn($product, 20);

        $this->postJson("/api/inventory/{$product->id}/opname", [
            'actual_quantity' => 18,
            'note' => 'Opname bulanan',
        ])->assertOk()->assertJsonPath('data.movement.quantity', '-2.000')
            ->assertJsonPath('data.inventory.quantity', '18.000');
    }

    public function test_movement_stores_quantity_before_and_after(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);
        $this->stockIn($product, 10);

        $this->postJson("/api/inventory/{$product->id}/stock-out", [
            'quantity' => 4,
        ])->assertOk()
            ->assertJsonPath('data.movement.quantity_before', '10.000')
            ->assertJsonPath('data.movement.quantity_after', '6.000')
            ->assertJsonPath('data.movement.quantity', '-4.000');
    }

    public function test_authenticated_user_is_recorded_on_movement(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        Sanctum::actingAs($owner);

        $this->stockIn($product, 5)
            ->assertJsonPath('data.movement.user.id', $owner->id)
            ->assertJsonPath('data.movement.user.name', $owner->name);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'user_id' => $owner->id,
        ]);
    }

    public function test_non_track_stock_product_is_rejected(): void
    {
        [$owner, $business] = $this->createOwner();
        $product = $this->createProduct($business, [
            'track_stock' => false,
            'minimum_stock' => null,
        ]);
        Sanctum::actingAs($owner);

        $this->postJson("/api/inventory/{$product->id}/stock-in", [
            'quantity' => 5,
        ])->assertUnprocessable()->assertJsonValidationErrors('product');
    }

    public function test_inventory_is_isolated_by_business(): void
    {
        [$ownerA] = $this->createOwner('owner-a@example.com', 'Toko A');
        [, $businessB] = $this->createOwner('owner-b@example.com', 'Toko B');
        $productB = $this->createProduct($businessB);
        Sanctum::actingAs($ownerA);

        $this->getJson("/api/inventory/{$productB->id}")->assertNotFound();
        $this->postJson("/api/inventory/{$productB->id}/stock-in", [
            'quantity' => 5,
        ])->assertNotFound();
    }

    public function test_inventory_permissions_are_enforced(): void
    {
        [, $business] = $this->createOwner();
        $product = $this->createProduct($business);
        $role = $this->createRole($business, ['inventory.view']);
        $employee = $this->createEmployee($business, $role);
        Sanctum::actingAs($employee);

        $this->getJson('/api/inventory')->assertOk();
        $this->postJson("/api/inventory/{$product->id}/stock-in", [
            'quantity' => 5,
        ])->assertForbidden();
    }

    public function test_low_stock_is_calculated_from_minimum_stock(): void
    {
        [$owner, $business] = $this->createOwner();
        $lowProduct = $this->createProduct($business, [
            'name' => 'Stok Rendah',
            'sku' => 'LOW-1',
            'barcode' => 'LOW-BC',
            'minimum_stock' => 5,
        ]);
        $safeProduct = $this->createProduct($business, [
            'name' => 'Stok Aman',
            'sku' => 'SAFE-1',
            'barcode' => 'SAFE-BC',
            'minimum_stock' => 5,
        ]);
        Sanctum::actingAs($owner);
        $this->stockIn($safeProduct, 10);

        $response = $this->getJson('/api/inventory?low_stock=1')->assertOk();
        $response->assertJsonPath('data.inventory.0.product.id', $lowProduct->id);
        $this->assertCount(1, $response->json('data.inventory'));
    }

    private function createOwner(
        string $email = 'owner@example.com',
        string $businessName = 'Toko Satu',
    ): array {
        $owner = User::factory()->create(['email' => $email]);
        $business = $owner->business()->create(['name' => $businessName]);

        return [$owner, $business];
    }

    private function createProduct(Business $business, array $overrides = []): Product
    {
        return $business->products()->create(array_merge([
            'name' => 'Air Mineral',
            'sku' => 'AM-001',
            'barcode' => '899000000001',
            'type' => 'product',
            'cost_price' => 2000,
            'selling_price' => 3000,
            'track_stock' => true,
            'minimum_stock' => 5,
            'is_active' => true,
        ], $overrides));
    }

    private function stockIn(Product $product, int|float|string $quantity): TestResponse
    {
        return $this->postJson("/api/inventory/{$product->id}/stock-in", [
            'quantity' => $quantity,
        ])->assertOk();
    }

    private function createRole(Business $business, array $permissions): Role
    {
        $role = $business->roles()->create(['name' => 'Inventory Viewer']);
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
