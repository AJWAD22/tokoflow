<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_category(): void
    {
        [$owner, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        Sanctum::actingAs($owner);

        $this->postJson('/api/categories', ['name' => 'Minuman'])
            ->assertCreated()
            ->assertJsonPath('data.category.name', 'Minuman');

        $this->assertDatabaseHas('categories', [
            'business_id' => $business->id,
            'name' => 'Minuman',
        ]);
    }

    public function test_owner_can_create_a_unit(): void
    {
        [$owner, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        Sanctum::actingAs($owner);

        $this->postJson('/api/units', ['name' => 'Pieces', 'abbreviation' => 'pcs'])
            ->assertCreated()
            ->assertJsonPath('data.unit.abbreviation', 'pcs');

        $this->assertDatabaseHas('units', [
            'business_id' => $business->id,
            'name' => 'Pieces',
        ]);
    }

    public function test_owner_can_create_a_product(): void
    {
        [$owner, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        $category = $business->categories()->create(['name' => 'Minuman']);
        $unit = $business->units()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/products', $this->productPayload([
            'category_id' => $category->id,
            'unit_id' => $unit->id,
        ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.product.name', 'Air Mineral')
            ->assertJsonPath('data.product.track_stock', true);

        $this->assertDatabaseHas('products', [
            'business_id' => $business->id,
            'sku' => 'AM-001',
        ]);
    }

    public function test_barcode_is_unique_within_a_business(): void
    {
        [$owner, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        Sanctum::actingAs($owner);
        $this->postJson('/api/products', $this->productPayload())->assertCreated();

        $this->postJson('/api/products', $this->productPayload([
            'name' => 'Produk Kedua',
            'sku' => 'AM-002',
        ]))->assertUnprocessable();

        [, $otherBusiness] = $this->createOwner('other@example.com', 'Toko Dua');
        $otherBusiness->products()->create($this->modelProductPayload([
            'name' => 'Produk Toko Dua',
            'sku' => 'AM-002',
        ]));

        $this->assertDatabaseCount('products', 2);
        $this->assertDatabaseHas('products', [
            'business_id' => $otherBusiness->id,
            'barcode' => '899000000001',
        ]);
    }

    public function test_sku_is_unique_within_a_business(): void
    {
        [$owner] = $this->createOwner('owner@example.com', 'Toko Satu');
        Sanctum::actingAs($owner);
        $this->postJson('/api/products', $this->productPayload())->assertCreated();

        $this->postJson('/api/products', $this->productPayload([
            'name' => 'Produk Kedua',
            'barcode' => '899000000002',
        ]))->assertUnprocessable();
    }

    public function test_product_and_master_data_are_isolated_by_business(): void
    {
        [$ownerA] = $this->createOwner('owner-a@example.com', 'Toko A');
        [, $businessB] = $this->createOwner('owner-b@example.com', 'Toko B');
        $categoryB = $businessB->categories()->create(['name' => 'Kategori B']);
        $unitB = $businessB->units()->create(['name' => 'Unit B']);
        $productB = $businessB->products()->create($this->modelProductPayload([
            'category_id' => $categoryB->id,
            'unit_id' => $unitB->id,
        ]));
        Sanctum::actingAs($ownerA);

        $this->getJson("/api/products/{$productB->id}")->assertNotFound();
        $this->postJson('/api/products', $this->productPayload([
            'category_id' => $categoryB->id,
            'unit_id' => $unitB->id,
        ]))->assertUnprocessable();
    }

    public function test_employee_with_products_view_can_list_products(): void
    {
        [, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        $role = $this->createRole($business, ['products.view']);
        $employee = $this->createEmployee($business, $role);
        $business->products()->create($this->modelProductPayload());
        Sanctum::actingAs($employee);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.products.0.name', 'Air Mineral');
    }

    public function test_employee_without_products_create_cannot_create_product(): void
    {
        [, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        $role = $this->createRole($business, ['products.view']);
        $employee = $this->createEmployee($business, $role);
        Sanctum::actingAs($employee);

        $this->postJson('/api/products', $this->productPayload())->assertForbidden();
    }

    public function test_service_never_tracks_stock(): void
    {
        [$owner] = $this->createOwner('owner@example.com', 'Toko Satu');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/products', $this->productPayload([
            'name' => 'Servis Komputer',
            'sku' => 'SVC-001',
            'barcode' => null,
            'type' => 'service',
            'track_stock' => true,
            'minimum_stock' => 5,
        ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.product.track_stock', false)
            ->assertJsonPath('data.product.minimum_stock', null);
    }

    public function test_product_can_be_found_by_barcode(): void
    {
        [$owner, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        $business->products()->create($this->modelProductPayload());
        Sanctum::actingAs($owner);

        $this->getJson('/api/products/barcode/899000000001')
            ->assertOk()
            ->assertJsonPath('data.product.sku', 'AM-001');
    }

    private function createOwner(string $email, string $businessName): array
    {
        $owner = User::factory()->create(['email' => $email]);
        $business = $owner->business()->create(['name' => $businessName]);

        return [$owner, $business];
    }

    private function createRole(Business $business, array $permissions): Role
    {
        $role = $business->roles()->create(['name' => 'Produk Viewer']);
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

    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Air Mineral',
            'sku' => 'AM-001',
            'barcode' => '899000000001',
            'type' => 'product',
            'cost_price' => 2000,
            'selling_price' => 3000,
            'track_stock' => true,
            'minimum_stock' => 5,
            'is_active' => true,
        ], $overrides);
    }

    private function modelProductPayload(array $overrides = []): array
    {
        return array_merge($this->productPayload(), [
            'description' => null,
        ], $overrides);
    }
}
