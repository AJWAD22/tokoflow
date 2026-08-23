<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UnitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $units = $request->user()->currentBusiness()->units()
            ->orderBy('name')
            ->get();

        return $this->success('Daftar satuan berhasil diambil', ['units' => $units]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('units', 'name')->where('business_id', $business->id),
            ],
            'abbreviation' => ['nullable', 'string', 'max:30'],
        ]);

        $unit = $business->units()->create($validated);

        return $this->success('Satuan berhasil dibuat', ['unit' => $unit], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $unit = $business->units()->findOrFail($id);
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('units', 'name')
                    ->where('business_id', $business->id)
                    ->ignore($unit->id),
            ],
            'abbreviation' => ['nullable', 'string', 'max:30'],
        ]);

        $unit->update($validated);

        return $this->success('Satuan berhasil diperbarui', ['unit' => $unit->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $unit = $request->user()->currentBusiness()->units()->findOrFail($id);

        if ($unit->products()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Satuan masih digunakan produk dan tidak dapat dihapus',
            ], 422);
        }

        $unit->delete();

        return $this->success('Satuan berhasil dihapus');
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
