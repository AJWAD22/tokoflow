<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->success('Kategori pengeluaran berhasil diambil', [
            'categories' => $request->user()->currentBusiness()->expenseCategories()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $data = $request->validate(['name' => ['required', 'string', 'max:255', Rule::unique('expense_categories')->where('business_id', $business->id)]]);

        return $this->success('Kategori berhasil dibuat', ['category' => $business->expenseCategories()->create($data)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $category = $business->expenseCategories()->findOrFail($id);
        $data = $request->validate(['name' => ['required', 'string', 'max:255', Rule::unique('expense_categories')->where('business_id', $business->id)->ignore($category->id)]]);
        $category->update($data);

        return $this->success('Kategori berhasil diperbarui', ['category' => $category]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $category = $request->user()->currentBusiness()->expenseCategories()->findOrFail($id);
        if ($category->expenses()->exists()) {
            return response()->json(['success' => false, 'message' => 'Kategori masih digunakan'], 422);
        }
        $category->delete();

        return $this->success('Kategori berhasil dihapus');
    }

    private function success(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }
}
