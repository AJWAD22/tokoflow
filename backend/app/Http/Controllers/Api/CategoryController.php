<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categories = $request->user()->currentBusiness()->categories()
            ->orderBy('name')
            ->get();

        return $this->success('Daftar kategori berhasil diambil', [
            'categories' => $categories,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->where('business_id', $business->id),
            ],
        ]);

        $category = $business->categories()->create($validated);

        return $this->success('Kategori berhasil dibuat', ['category' => $category], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $category = $business->categories()->findOrFail($id);
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')
                    ->where('business_id', $business->id)
                    ->ignore($category->id),
            ],
        ]);

        $category->update($validated);

        return $this->success('Kategori berhasil diperbarui', [
            'category' => $category->fresh(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $category = $request->user()->currentBusiness()->categories()->findOrFail($id);

        if ($category->products()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Kategori masih digunakan produk dan tidak dapat dihapus',
            ], 422);
        }

        $category->delete();

        return $this->success('Kategori berhasil dihapus');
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
