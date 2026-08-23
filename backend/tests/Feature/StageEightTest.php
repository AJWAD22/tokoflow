<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Business;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StageEightTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_automatically_gets_main_branch_and_owner_can_manage_branches(): void
    {
        [$owner, $business] = $this->owner();
        $this->assertDatabaseHas('branches', ['business_id' => $business->id, 'name' => 'Cabang Utama']);
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/branches', ['name' => 'Cabang Dua', 'code' => 'C02'])
            ->assertCreated()->json('data.branch.id');
        $this->getJson('/api/branches')->assertOk()->assertJsonCount(2, 'data.branches');
        $this->putJson("/api/branches/{$id}", ['name' => 'Cabang 2', 'code' => 'C02'])->assertOk();
    }

    public function test_branch_is_isolated_by_business(): void
    {
        [$ownerA] = $this->owner('a@example.com', 'A');
        [, $businessB] = $this->owner('b@example.com', 'B');
        Sanctum::actingAs($ownerA);
        $this->getJson('/api/branches/'.$businessB->branches()->first()->id)->assertNotFound();
    }

    public function test_inventory_and_sale_stock_are_separate_per_branch(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $main = $business->branches()->first();
        $second = $business->branches()->create(['name' => 'Cabang Dua', 'code' => 'C02']);
        $product = $this->product($business);
        $this->withHeader('X-Branch-Id', $main->id)->postJson("/api/inventory/{$product->id}/stock-in", ['quantity' => 10])->assertOk();
        $this->withHeader('X-Branch-Id', $second->id)->postJson("/api/inventory/{$product->id}/stock-in", ['quantity' => 20])->assertOk();

        $sale = $this->sale($second->id);
        $this->withHeader('X-Branch-Id', $second->id)->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => 2])->assertCreated();
        $this->postJson("/api/sales/{$sale->id}/checkout", ['payments' => [['method' => 'cash', 'amount' => 6000]]])->assertOk();

        $this->assertDatabaseHas('inventories', ['branch_id' => $main->id, 'product_id' => $product->id, 'quantity' => 10]);
        $this->assertDatabaseHas('inventories', ['branch_id' => $second->id, 'product_id' => $product->id, 'quantity' => 18]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'branch_id' => $second->id]);
    }

    public function test_employee_cannot_override_assigned_branch(): void
    {
        [, $business] = $this->owner();
        $main = $business->branches()->first();
        $second = $business->branches()->create(['name' => 'Cabang Dua']);
        $product = $this->product($business);
        $employee = $this->employee($business, $main->id, ['inventory.view']);
        $product->inventories()->create(['business_id' => $business->id, 'branch_id' => $main->id, 'quantity' => 4]);
        $product->inventories()->create(['business_id' => $business->id, 'branch_id' => $second->id, 'quantity' => 99]);
        Sanctum::actingAs($employee);

        $this->withHeader('X-Branch-Id', $second->id)->getJson('/api/inventory')
            ->assertOk()->assertJsonPath('data.inventory.0.quantity', '4.000');
    }

    public function test_dashboard_excludes_void_and_supports_all_or_single_branch(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $main = $business->branches()->first();
        $second = $business->branches()->create(['name' => 'Cabang Dua']);
        $this->manualCompletedSale($business, $main->id, 10000);
        $this->manualCompletedSale($business, $second->id, 5000);
        $this->manualCompletedSale($business, $main->id, 9000, 'voided');

        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.sales_total', '15000.00');
        $this->getJson('/api/dashboard?branch_id='.$main->id)->assertOk()->assertJsonPath('data.sales_total', '10000.00');
    }

    public function test_profit_uses_sale_item_cost_snapshot_and_bonus_cost(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $branch = $business->branches()->first();
        $product = $this->product($business);
        $product->inventories()->create(['business_id' => $business->id, 'branch_id' => $branch->id, 'quantity' => 20]);
        $sale = $this->sale($branch->id);
        $this->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => 1])->assertCreated();
        $this->postJson("/api/sales/{$sale->id}/bonus", ['product_id' => $product->id, 'quantity' => 1])->assertCreated();
        $this->postJson("/api/sales/{$sale->id}/checkout", ['payments' => [['method' => 'cash', 'amount' => 3000]]])->assertOk();
        $product->update(['cost_price' => 9000]);

        $this->getJson('/api/reports/profit')->assertOk()
            ->assertJsonPath('data.cost_of_goods', '4000.00')
            ->assertJsonPath('data.gross_profit', '-1000.00');
    }

    public function test_completed_return_reduces_net_sales_and_snapshot_cogs(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $branch = $business->branches()->first();
        $product = $this->product($business);
        $product->inventories()->create(['business_id' => $business->id, 'branch_id' => $branch->id, 'quantity' => 10]);
        $sale = $this->sale($branch->id);
        $item = $this->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => 2])->assertCreated()->json('data.sale.items.0.id');
        $this->postJson("/api/sales/{$sale->id}/checkout", ['payments' => [['method' => 'cash', 'amount' => 6000]]])->assertOk();
        $this->postJson("/api/sales/{$sale->id}/returns", [
            'refund_method' => 'cash', 'items' => [['sale_item_id' => $item, 'quantity' => 1, 'restock' => true]],
        ])->assertCreated();

        $this->getJson('/api/reports/profit')->assertOk()
            ->assertJsonPath('data.returns', '3000.00')->assertJsonPath('data.net_sales', '3000.00')
            ->assertJsonPath('data.cost_of_goods', '2000.00')->assertJsonPath('data.gross_profit', '1000.00');
        $this->assertDatabaseHas('inventories', ['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 9]);
    }

    public function test_expense_affects_dashboard_and_is_scoped_to_branch(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $branch = $business->branches()->first();
        $this->manualCompletedSale($business, $branch->id, 5000);
        $this->withHeader('X-Branch-Id', $branch->id)->postJson('/api/expenses', [
            'amount' => 1000, 'description' => 'Listrik', 'expense_date' => now()->toDateString(),
        ])->assertCreated();

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.expenses_total', '1000.00')->assertJsonPath('data.net_summary', '4000.00');
        $this->assertDatabaseHas('expenses', ['branch_id' => $branch->id, 'amount' => 1000]);
    }

    public function test_report_and_activity_permissions_and_business_isolation(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $this->postJson('/api/products', [
            'name' => 'Teh', 'type' => 'product', 'cost_price' => 1000,
            'selling_price' => 2000, 'track_stock' => false,
        ])->assertCreated();
        $this->getJson('/api/activity-logs')->assertOk()->assertJsonPath('data.data.0.action', 'product_created');

        $employee = $this->employee($business, $business->branches()->first()->id, []);
        Sanctum::actingAs($employee);
        $this->getJson('/api/reports/sales')->assertForbidden();
        $this->getJson('/api/reports/profit')->assertForbidden();
        $this->getJson('/api/activity-logs')->assertForbidden();
    }

    public function test_all_report_endpoints_return_success(): void
    {
        [$owner] = $this->owner();
        Sanctum::actingAs($owner);
        foreach (['sales', 'products', 'inventory', 'expenses', 'returns', 'payments', 'profit'] as $report) {
            $this->getJson("/api/reports/{$report}")->assertOk()->assertJsonPath('success', true);
        }
    }

    public function test_employee_sales_are_restricted_to_assigned_branch(): void
    {
        [, $business] = $this->owner();
        $main = $business->branches()->first();
        $second = $business->branches()->create(['name' => 'Cabang Dua']);
        $sale = $this->manualCompletedSale($business, $second->id, 5000);
        $employee = $this->employee($business, $main->id, ['sales.view']);
        Sanctum::actingAs($employee);

        $this->withHeader('X-Branch-Id', $second->id)->getJson('/api/sales')->assertOk()->assertJsonCount(0, 'data.sales');
        $this->getJson("/api/sales/{$sale->id}")->assertNotFound();
    }

    public function test_reports_view_does_not_expose_cost_or_profit_without_profit_permission(): void
    {
        [, $business] = $this->owner();
        $employee = $this->employee($business, $business->branches()->first()->id, ['reports.view']);
        Sanctum::actingAs($employee);

        $this->getJson('/api/reports/sales')->assertOk()->assertJsonMissingPath('data.total_bonus_cost');
        $this->getJson('/api/reports/inventory')->assertOk()->assertJsonMissingPath('data.inventory_value');
        $this->getJson('/api/reports/profit')->assertForbidden();
    }

    public function test_reports_filter_single_branch(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $main = $business->branches()->first();
        $second = $business->branches()->create(['name' => 'Cabang Dua']);
        $this->manualCompletedSale($business, $main->id, 4000);
        $this->manualCompletedSale($business, $second->id, 9000);

        $this->getJson('/api/reports/sales?branch_id='.$second->id)
            ->assertOk()->assertJsonPath('data.sales_total', '9000.00')->assertJsonPath('data.sales_count', 1);
    }

    public function test_void_restores_stock_only_to_sale_branch(): void
    {
        [$owner, $business] = $this->owner();
        Sanctum::actingAs($owner);
        $main = $business->branches()->first();
        $second = $business->branches()->create(['name' => 'Cabang Dua']);
        $product = $this->product($business);
        $product->inventories()->create(['business_id' => $business->id, 'branch_id' => $main->id, 'quantity' => 5]);
        $product->inventories()->create(['business_id' => $business->id, 'branch_id' => $second->id, 'quantity' => 8]);
        $sale = $this->sale($second->id);
        $this->postJson("/api/sales/{$sale->id}/items", ['product_id' => $product->id, 'quantity' => 2])->assertCreated();
        $this->postJson("/api/sales/{$sale->id}/checkout", ['payments' => [['method' => 'cash', 'amount' => 6000]]])->assertOk();
        $this->postJson("/api/sales/{$sale->id}/void", ['reason' => 'Salah input'])->assertOk();

        $this->assertDatabaseHas('inventories', ['branch_id' => $main->id, 'product_id' => $product->id, 'quantity' => 5]);
        $this->assertDatabaseHas('inventories', ['branch_id' => $second->id, 'product_id' => $product->id, 'quantity' => 8]);
    }

    public function test_activity_logs_are_isolated_by_business(): void
    {
        [$ownerA, $businessA] = $this->owner('a@example.com', 'A');
        [, $businessB] = $this->owner('b@example.com', 'B');
        ActivityLog::create(['business_id' => $businessA->id, 'user_id' => $ownerA->id, 'action' => 'login', 'description' => 'A']);
        ActivityLog::create(['business_id' => $businessB->id, 'user_id' => $businessB->owner_id, 'action' => 'login', 'description' => 'B']);
        Sanctum::actingAs($ownerA);

        $this->getJson('/api/activity-logs')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.description', 'A');
    }

    public function test_end_to_end_mvp_smoke_flow(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Owner Smoke', 'email' => 'smoke@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'business_name' => 'Toko Smoke',
        ])->assertCreated();
        $owner = User::where('email', 'smoke@example.com')->firstOrFail();
        $business = $owner->business;
        $branch = $business->branches()->firstOrFail();
        Sanctum::actingAs($owner);

        $roleId = $this->postJson('/api/roles', [
            'name' => 'Kasir Smoke',
            'permissions' => ['dashboard.view', 'sales.view', 'sales.create', 'sales.discount', 'sales.bonus', 'sales.refund'],
        ])->assertCreated()->json('data.role.id');
        $this->postJson('/api/employees', [
            'name' => 'Budi Smoke', 'email' => 'cashier-smoke@example.com', 'password' => 'password123',
            'role_id' => $roleId, 'branch_id' => $branch->id,
        ])->assertCreated();
        $categoryId = $this->postJson('/api/categories', ['name' => 'Minuman'])->assertCreated()->json('data.category.id');
        $unitId = $this->postJson('/api/units', ['name' => 'Pieces', 'abbreviation' => 'pcs'])->assertCreated()->json('data.unit.id');
        $productId = $this->postJson('/api/products', [
            'category_id' => $categoryId, 'unit_id' => $unitId, 'name' => 'Aqua Smoke',
            'type' => 'product', 'cost_price' => 2000, 'selling_price' => 3000,
            'track_stock' => true, 'minimum_stock' => 2,
        ])->assertCreated()->json('data.product.id');
        $this->withHeader('X-Branch-Id', $branch->id)->postJson("/api/inventory/{$productId}/stock-in", ['quantity' => 20])->assertOk();

        $cashier = User::where('email', 'cashier-smoke@example.com')->firstOrFail();
        Sanctum::actingAs($cashier);
        $saleId = $this->postJson('/api/sales')->assertCreated()->json('data.sale.id');
        $itemId = $this->postJson("/api/sales/{$saleId}/items", ['product_id' => $productId, 'quantity' => 2])
            ->assertCreated()->json('data.sale.items.0.id');
        $this->putJson("/api/sales/{$saleId}/discount", ['discount_type' => 'amount', 'discount_value' => 1000])->assertOk();
        $this->postJson("/api/sales/{$saleId}/bonus", ['product_id' => $productId, 'quantity' => 1])->assertCreated();
        $this->postJson("/api/sales/{$saleId}/checkout", ['payments' => [['method' => 'cash', 'amount' => 5000]]])->assertOk();
        $this->postJson("/api/sales/{$saleId}/returns", [
            'refund_method' => 'cash', 'reason' => 'Kemasan rusak',
            'items' => [['sale_item_id' => $itemId, 'quantity' => 1, 'restock' => true]],
        ])->assertCreated();
        $this->assertDatabaseHas('inventories', ['branch_id' => $branch->id, 'product_id' => $productId, 'quantity' => 18]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/expenses', ['amount' => 500, 'description' => 'Parkir', 'expense_date' => now()->toDateString()])->assertCreated();
        $this->getJson('/api/dashboard')->assertOk();
        $this->getJson('/api/reports/profit')->assertOk()->assertJsonPath('data.cost_of_goods', '4000.00');
        $this->getJson('/api/activity-logs')->assertOk()->assertJsonFragment(['action' => 'sale_completed']);
    }

    private function owner(string $email = 'owner@example.com', string $name = 'Toko'): array
    {
        $owner = User::factory()->create(['email' => $email]);

        return [$owner, $owner->business()->create(['name' => $name])];
    }

    private function product(Business $business): Product
    {
        return $business->products()->create([
            'name' => 'Aqua', 'sku' => 'AQ-1', 'type' => 'product', 'cost_price' => 2000,
            'selling_price' => 3000, 'track_stock' => true, 'minimum_stock' => 2, 'is_active' => true,
        ]);
    }

    private function sale(int $branchId): Sale
    {
        $id = $this->withHeader('X-Branch-Id', $branchId)->postJson('/api/sales')->assertCreated()->json('data.sale.id');

        return Sale::findOrFail($id);
    }

    private function employee(Business $business, int $branchId, array $permissions): User
    {
        $role = $business->roles()->create(['name' => 'Pegawai '.uniqid()]);
        $role->permissions()->createMany(collect($permissions)->map(fn ($p) => ['permission' => $p])->all());
        $user = User::factory()->create();
        $business->memberships()->create(['user_id' => $user->id, 'role_id' => $role->id, 'branch_id' => $branchId, 'is_active' => true]);

        return $user;
    }

    private function manualCompletedSale(Business $business, int $branchId, float $total, string $status = 'completed'): Sale
    {
        return $business->sales()->create([
            'branch_id' => $branchId, 'user_id' => $business->owner_id, 'invoice_number' => uniqid('INV-'),
            'status' => $status, 'subtotal' => $total, 'grand_total' => $total,
            'payment_status' => 'paid', 'completed_at' => now(),
        ]);
    }
}
