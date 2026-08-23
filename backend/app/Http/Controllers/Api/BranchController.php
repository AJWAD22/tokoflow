<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->success('Daftar cabang berhasil diambil', [
            'branches' => $request->user()->currentBusiness()->branches()->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->business;
        $data = $request->validate($this->rules($business->id));
        $branch = DB::transaction(function () use ($business, $data): Branch {
            $branch = $business->branches()->create($data);
            $now = now();
            $business->products()->where('track_stock', true)->where('type', 'product')
                ->select('id')->orderBy('id')->each(function ($product) use ($business, $branch, $now): void {
                    DB::table('inventories')->insertOrIgnore([
                        'business_id' => $business->id, 'branch_id' => $branch->id,
                        'product_id' => $product->id, 'quantity' => 0,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                });

            return $branch;
        });

        return $this->success('Cabang berhasil dibuat', ['branch' => $branch], 201);
    }

    public function show(Request $request, int $branch): JsonResponse
    {
        return $this->success('Cabang berhasil diambil', [
            'branch' => $request->user()->business->branches()->findOrFail($branch),
        ]);
    }

    public function update(Request $request, int $branch): JsonResponse
    {
        $business = $request->user()->business;
        $branch = $business->branches()->findOrFail($branch);
        $data = $request->validate($this->rules($business->id, $branch->id));
        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $branch->is_active
            && $business->branches()->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages(['is_active' => ['Minimal satu cabang harus tetap aktif.']]);
        }
        $branch->update($data);

        return $this->success('Cabang berhasil diperbarui', ['branch' => $branch->fresh()]);
    }

    public function destroy(Request $request, int $branch): JsonResponse
    {
        $branch = $request->user()->business->branches()->findOrFail($branch);
        if ($request->user()->business->branches()->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages(['branch' => ['Cabang aktif terakhir tidak dapat dinonaktifkan.']]);
        }
        $branch->update(['is_active' => false]);

        return $this->success('Cabang dinonaktifkan', ['branch' => $branch->fresh()]);
    }

    private function rules(int $businessId, ?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('branches')->where('business_id', $businessId)->ignore($ignoreId)],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('branches')->where('business_id', $businessId)->ignore($ignoreId)],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function success(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }
}
