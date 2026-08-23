<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\ActivityLogger;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): JsonResponse
    {
        $roles = $request->user()->business->roles()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => $this->roleData($role));

        return $this->success('Daftar role berhasil diambil', ['roles' => $roles]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->business;
        $validated = $request->validate($this->rules($business->id));

        $role = DB::transaction(function () use ($business, $validated): Role {
            $role = $business->roles()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
            ]);
            $this->replacePermissions($role, $validated['permissions'] ?? []);

            return $role->load('permissions');
        });
        $this->activityLogger->log($request->user(), 'role_created', $role, "Role {$role->name} dibuat");

        return $this->success('Role berhasil dibuat', ['role' => $this->roleData($role)], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $role = $this->findRole($request, $id);

        return $this->success('Role berhasil diambil', ['role' => $this->roleData($role)]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $role = $this->findRole($request, $id);
        $validated = $request->validate($this->rules($role->business_id, $role->id, true));

        DB::transaction(function () use ($role, $validated): void {
            $role->update(collect($validated)->only(['name', 'description'])->all());

            if (array_key_exists('permissions', $validated)) {
                $this->replacePermissions($role, $validated['permissions']);
            }
        });
        $this->activityLogger->log($request->user(), 'role_updated', $role, "Role {$role->name} diperbarui");

        return $this->success('Role berhasil diperbarui', [
            'role' => $this->roleData($role->fresh()->load('permissions')),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $role = $this->findRole($request, $id);

        if ($role->memberships()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Role masih digunakan pegawai dan tidak dapat dihapus',
            ], 422);
        }

        $role->delete();

        return $this->success('Role berhasil dihapus');
    }

    private function findRole(Request $request, int $id): Role
    {
        return $request->user()->business->roles()
            ->with('permissions')
            ->findOrFail($id);
    }

    private function rules(int $businessId, ?int $roleId = null, bool $updating = false): array
    {
        $nameRule = Rule::unique('roles', 'name')
            ->where('business_id', $businessId)
            ->ignore($roleId);

        return [
            'name' => [$updating ? 'sometimes' : 'required', 'string', 'max:255', $nameRule],
            'description' => ['sometimes', 'nullable', 'string'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::ALL)],
        ];
    }

    private function replacePermissions(Role $role, array $permissions): void
    {
        $role->permissions()->delete();
        $role->permissions()->createMany(
            collect($permissions)->unique()->map(
                fn (string $permission): array => ['permission' => $permission],
            )->values()->all(),
        );
    }

    private function roleData(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'description' => $role->description,
            'permissions' => $role->permissions->pluck('permission')->values(),
        ];
    }

    private function success(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }
}
