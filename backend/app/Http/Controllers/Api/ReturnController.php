<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Services\ReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReturnController extends Controller
{
    public function __construct(private readonly ReturnService $returnService) {}

    public function store(Request $request, int $sale): JsonResponse
    {
        $sale = $this->findSale($request, $sale);
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
            'refund_method' => ['required', Rule::in(['cash', 'qris', 'transfer', 'other'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'items.*.restock' => ['required', 'boolean'],
            'items.*.condition' => ['nullable', 'string', 'max:255'],
        ]);
        $saleReturn = $this->returnService->create($sale, $request->user(), $validated);

        return $this->success('Retur berhasil diproses', ['return' => $saleReturn], 201);
    }

    public function saleReturns(Request $request, int $sale): JsonResponse
    {
        $sale = $this->findSale($request, $sale);

        return $this->success('Daftar retur berhasil diambil', [
            'returns' => $sale->returns()->withCount('items')->latest()->get(),
        ]);
    }

    public function show(Request $request, int $return): JsonResponse
    {
        $query = $request->user()->currentBusiness()->saleReturns();
        if (! $request->user()->isOwner()) {
            $query->where('branch_id', $request->user()->membership->branch_id);
        }
        $saleReturn = $query->findOrFail($return);

        return $this->success('Detail retur berhasil diambil', [
            'return' => $this->returnService->load($saleReturn),
        ]);
    }

    public function void(Request $request, int $sale): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $sale = $this->findSale($request, $sale);
        $sale = $this->returnService->void($sale, $request->user(), $validated['reason']);

        return $this->success('Transaksi berhasil di-void', ['sale' => $sale]);
    }

    private function success(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function findSale(Request $request, int $id): Sale
    {
        $query = $request->user()->currentBusiness()->sales();
        if (! $request->user()->isOwner()) {
            $query->where('branch_id', $request->user()->membership->branch_id);
        }

        return $query->findOrFail($id);
    }
}
