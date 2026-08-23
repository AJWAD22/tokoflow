<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkforceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_role(): void
    {
        [$owner] = $this->createOwner('owner@example.com', 'Toko Satu');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/roles', [
            'name' => 'Kasir',
            'description' => 'Pegawai kasir',
            'permissions' => ['dashboard.view', 'business.view'],
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.role.name', 'Kasir');

        $this->assertEqualsCanonicalizing(
            ['dashboard.view', 'business.view'],
            $response->json('data.role.permissions'),
        );

        $this->assertDatabaseHas('roles', ['name' => 'Kasir']);
        $this->assertDatabaseHas('role_permissions', ['permission' => 'business.view']);
    }

    public function test_owner_can_create_an_employee(): void
    {
        [$owner, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        $role = $this->createRole($business, 'Kasir');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/employees', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'password',
            'role_id' => $role->id,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.employee.email', 'budi@example.com')
            ->assertJsonPath('data.employee.role.name', 'Kasir')
            ->assertJsonPath('data.employee.is_active', true);

        $employee = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertDatabaseHas('business_user', [
            'user_id' => $employee->id,
            'business_id' => $business->id,
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    public function test_employee_can_login_and_receive_role_and_permissions(): void
    {
        [, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        $role = $this->createRole($business, 'Kasir', ['dashboard.view']);
        $employee = User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'password',
        ]);
        $business->memberships()->create([
            'user_id' => $employee->id,
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'budi@example.com',
            'password' => 'password',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.is_owner', false)
            ->assertJsonPath('data.role.name', 'Kasir')
            ->assertJsonPath('data.permissions.0', 'dashboard.view')
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_employee_cannot_manage_roles_or_employees(): void
    {
        [, $business] = $this->createOwner('owner@example.com', 'Toko Satu');
        $role = $this->createRole($business, 'Kasir');
        $employee = User::factory()->create();
        $business->memberships()->create([
            'user_id' => $employee->id,
            'role_id' => $role->id,
        ]);
        Sanctum::actingAs($employee);

        $this->postJson('/api/roles', [
            'name' => 'Manager',
            'permissions' => [],
        ])->assertForbidden();

        $this->postJson('/api/employees', [
            'name' => 'Pegawai Baru',
            'email' => 'baru@example.com',
            'password' => 'password',
            'role_id' => $role->id,
        ])->assertForbidden();
    }

    public function test_business_data_is_isolated(): void
    {
        [$ownerA] = $this->createOwner('owner-a@example.com', 'Toko A');
        [, $businessB] = $this->createOwner('owner-b@example.com', 'Toko B');
        $roleB = $this->createRole($businessB, 'Kasir B');
        $employeeB = User::factory()->create(['email' => 'pegawai-b@example.com']);
        $businessB->memberships()->create([
            'user_id' => $employeeB->id,
            'role_id' => $roleB->id,
        ]);
        Sanctum::actingAs($ownerA);

        $this->getJson("/api/employees/{$employeeB->id}")->assertNotFound();

        $this->postJson('/api/employees', [
            'name' => 'Penyusup',
            'email' => 'penyusup@example.com',
            'password' => 'password',
            'role_id' => $roleB->id,
        ])->assertUnprocessable();
    }

    public function test_owner_cannot_be_deleted_through_employee_endpoint(): void
    {
        [$owner] = $this->createOwner('owner@example.com', 'Toko Satu');
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/employees/{$owner->id}")
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('users', ['id' => $owner->id]);
    }

    private function createOwner(string $email, string $businessName): array
    {
        $owner = User::factory()->create(['email' => $email]);
        $business = $owner->business()->create(['name' => $businessName]);

        return [$owner, $business];
    }

    private function createRole(
        Business $business,
        string $name,
        array $permissions = ['dashboard.view'],
    ): Role {
        $role = $business->roles()->create(['name' => $name]);
        $role->permissions()->createMany(
            collect($permissions)->map(
                fn (string $permission): array => ['permission' => $permission],
            )->all(),
        );

        return $role;
    }
}
