<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'business_name' => ['required', 'string', 'max:255'],
        ]);

        $result = DB::transaction(function () use ($validated): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            $business = $user->business()->create([
                'name' => $validated['business_name'],
            ]);

            $user->setRelation('business', $business);

            return [
                'token' => $user->createToken('tokoflow-mobile')->plainTextToken,
                'profile' => $this->profileData($user),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil',
            'data' => [
                'token' => $result['token'],
                'token_type' => 'Bearer',
                ...$result['profile'],
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with([
            'business',
            'membership.business',
            'membership.branch',
            'membership.role.permissions',
        ])->where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password tidak valid',
            ], 422);
        }

        if (! $user->isOwner() && $user->membership?->is_active !== true) {
            return response()->json([
                'success' => false,
                'message' => 'Akun pegawai tidak aktif',
            ], 403);
        }

        $this->activityLogger->log(
            $user, 'login', $user, "{$user->name} login", [], $user->membership?->branch_id,
        );

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'token' => $user->createToken('tokoflow-mobile')->plainTextToken,
                'token_type' => 'Bearer',
                ...$this->profileData($user),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'business',
            'membership.business',
            'membership.branch',
            'membership.role.permissions',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Profil pengguna berhasil diambil',
            'data' => $this->profileData($user),
        ]);
    }

    private function profileData(User $user): array
    {
        $isOwner = $user->isOwner();
        $role = $isOwner ? null : $user->membership?->role;

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'business' => $user->currentBusiness(),
            'branches' => $user->isOwner()
                ? $user->currentBusiness()->branches()->where('is_active', true)->orderBy('name')->get()
                : collect([$user->membership?->branch])->filter()->values(),
            'branch' => $user->membership?->branch,
            'is_owner' => $isOwner,
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
            ] : null,
            'permissions' => $isOwner
                ? ['*']
                : $role?->permissions->pluck('permission')->values()->all() ?? [],
        ];
    }
}
