<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BusinessMembership;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmployeeController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): JsonResponse
    {
        $employees = $request->user()->business->memberships()
            ->with(['user', 'role.permissions', 'branch'])
            ->latest()
            ->get()
            ->map(fn (BusinessMembership $membership): array => $this->employeeData($membership));

        return $this->success('Daftar pegawai berhasil diambil', ['employees' => $employees]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->business;
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where('business_id', $business->id),
            ],
            'branch_id' => [
                'nullable', 'integer',
                Rule::exists('branches', 'id')->where('business_id', $business->id),
            ],
        ]);

        $membership = DB::transaction(function () use ($business, $validated): BusinessMembership {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            return $business->memberships()->create([
                'user_id' => $user->id,
                'role_id' => $validated['role_id'],
                'branch_id' => $validated['branch_id']
                    ?? $business->branches()->where('is_active', true)->orderBy('id')->value('id'),
                'is_active' => true,
            ])->load(['user', 'role.permissions', 'branch']);
        });
        $this->activityLogger->log(
            $request->user(), 'employee_created', $membership->user,
            "Pegawai {$membership->user->name} dibuat", [], $membership->branch_id,
        );

        return $this->success(
            'Pegawai berhasil dibuat',
            ['employee' => $this->employeeData($membership)],
            201,
        );
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $membership = $this->findMembership($request, $id);

        return $this->success('Pegawai berhasil diambil', [
            'employee' => $this->employeeData($membership),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $membership = $this->findMembership($request, $id);
        $business = $request->user()->business;
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($membership->user_id),
            ],
            'role_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('roles', 'id')->where('business_id', $business->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'branch_id' => [
                'sometimes', 'required', 'integer',
                Rule::exists('branches', 'id')->where('business_id', $business->id),
            ],
        ]);

        DB::transaction(function () use ($membership, $validated): void {
            $membership->user->update(collect($validated)->only(['name', 'email'])->all());
            $membership->update(collect($validated)->only(['role_id', 'branch_id', 'is_active'])->all());

            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                $membership->user->tokens()->delete();
            }
        });
        $this->activityLogger->log(
            $request->user(), 'employee_updated', $membership->user,
            "Pegawai {$membership->user->name} diperbarui", [], $membership->branch_id,
        );

        return $this->success('Pegawai berhasil diperbarui', [
            'employee' => $this->employeeData(
                $membership->fresh()->load(['user', 'role.permissions', 'branch']),
            ),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($request->user()->business->owner_id === $id) {
            return response()->json([
                'success' => false,
                'message' => 'Owner tidak dapat dihapus melalui fitur pegawai',
            ], 422);
        }

        $membership = $this->findMembership($request, $id);
        $membership->update(['is_active' => false]);
        $membership->user->tokens()->delete();

        return $this->success('Pegawai berhasil dinonaktifkan');
    }

    private function findMembership(Request $request, int $userId): BusinessMembership
    {
        return $request->user()->business->memberships()
            ->with(['user', 'role.permissions', 'branch'])
            ->where('user_id', $userId)
            ->firstOrFail();
    }

    private function employeeData(BusinessMembership $membership): array
    {
        return [
            'id' => $membership->user->id,
            'name' => $membership->user->name,
            'email' => $membership->user->email,
            'is_active' => $membership->is_active,
            'role' => [
                'id' => $membership->role->id,
                'name' => $membership->role->name,
            ],
            'permissions' => $membership->role->permissions->pluck('permission')->values(),
            'branch' => $membership->branch,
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
