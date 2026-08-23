<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Services\BranchContext;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SaleController extends Controller
{
    public function __construct(
        private readonly SaleService $saleService,
        private readonly InventoryService $inventoryService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'held', 'completed', 'cancelled', 'voided'])],
            'search' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $branch = $this->branchContext->operation($request);
        $sales = $request->user()->currentBusiness()->sales()
            ->where('branch_id', $branch->id)
            ->with('user:id,name,email')
            ->withCount('items')
            ->when($request->filled('status'), fn (Builder $query) => $query
                ->where('status', $request->string('status')))
            ->when($request->filled('search'), fn (Builder $query) => $query
                ->where('invoice_number', 'like', '%'.$request->string('search')->trim().'%'))
            ->when($request->filled('date_from'), fn (Builder $query) => $query
                ->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn (Builder $query) => $query
                ->whereDate('created_at', '<=', $request->date('date_to')))
            ->latest()
            ->limit(100)
            ->get();

        return $this->success('Daftar transaksi berhasil diambil', ['sales' => $sales]);
    }

    public function products(Request $request): JsonResponse
    {
        $branch = $this->branchContext->operation($request);
        $products = $request->user()->currentBusiness()->products()
            ->where('is_active', true)
            ->with(['unit', 'inventories' => fn ($query) => $query->where('branch_id', $branch->id)])
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', $search)
                        ->orWhere('sku', 'like', $search)
                        ->orWhere('barcode', 'like', $search);
                });
            })
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(function (Product $product) use ($branch): array {
                $quantity = null;
                if ($product->track_stock) {
                    $quantity = ($product->inventories->first()
                        ?? $this->inventoryService->ensureInventory($product, $branch->id))->quantity;
                }

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'type' => $product->type,
                    'selling_price' => $product->selling_price,
                    'track_stock' => $product->track_stock,
                    'available_stock' => $quantity,
                    'unit' => $product->unit,
                ];
            });

        return $this->success('Produk kasir berhasil diambil', ['products' => $products]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $sale = $this->saleService->create(
            $request->user(), $validated['note'] ?? null,
            $this->branchContext->operation($request)->id,
        );

        return $this->success('Transaksi berhasil dibuat', ['sale' => $sale], 201);
    }

    public function show(Request $request, int $sale): JsonResponse
    {
        return $this->success('Transaksi berhasil diambil', [
            'sale' => $this->saleService->load($this->findSale($request, $sale)),
        ]);
    }

    public function update(Request $request, int $sale): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['draft'])],
        ]);
        $sale = $this->saleService->updateSale($this->findSale($request, $sale), $validated);

        return $this->success('Transaksi berhasil diperbarui', ['sale' => $sale]);
    }

    public function storeItem(Request $request, int $sale): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'required_without:name'],
            'name' => ['nullable', 'required_without:product_id', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'unit_price' => ['nullable', 'required_without:product_id', 'numeric', 'min:0', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $sale = $this->saleService->addItem(
            $this->findSale($request, $sale),
            $request->user(),
            $validated,
        );

        return $this->success('Item berhasil ditambahkan', ['sale' => $sale], 201);
    }

    public function updateItem(Request $request, int $sale, int $item): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['sometimes', 'numeric', 'gt:0', 'decimal:0,3'],
            'unit_price' => ['sometimes', 'numeric', 'min:0', 'decimal:0,2'],
            'discount_type' => ['sometimes', 'required_with:discount_value', Rule::in(['percent', 'amount'])],
            'discount_value' => ['sometimes', 'required_with:discount_type', 'numeric', 'min:0', 'decimal:0,2'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $saleModel = $this->findSale($request, $sale);
        $itemModel = $saleModel->items()->findOrFail($item);
        $saleModel = $this->saleService->updateItem(
            $saleModel,
            $itemModel,
            $request->user(),
            $validated,
        );

        return $this->success('Item berhasil diperbarui', ['sale' => $saleModel]);
    }

    public function destroyItem(Request $request, int $sale, int $item): JsonResponse
    {
        $saleModel = $this->findSale($request, $sale);
        $itemModel = $saleModel->items()->findOrFail($item);
        $saleModel = $this->saleService->deleteItem($saleModel, $itemModel);

        return $this->success('Item berhasil dihapus', ['sale' => $saleModel]);
    }

    public function hold(Request $request, int $sale): JsonResponse
    {
        $sale = $this->saleService->hold($this->findSale($request, $sale));

        return $this->success('Transaksi berhasil ditahan', ['sale' => $sale]);
    }

    public function discount(Request $request, int $sale): JsonResponse
    {
        $validated = $request->validate([
            'discount_type' => ['required', Rule::in(['percent', 'amount'])],
            'discount_value' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
        ]);
        $sale = $this->saleService->discountSale(
            $this->findSale($request, $sale),
            $validated['discount_type'],
            $validated['discount_value'],
        );

        return $this->success('Diskon transaksi berhasil diterapkan', ['sale' => $sale]);
    }

    public function bonus(Request $request, int $sale): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $sale = $this->saleService->addBonus($this->findSale($request, $sale), $validated);

        return $this->success('Bonus berhasil ditambahkan', ['sale' => $sale], 201);
    }

    public function applyPromotions(Request $request, int $sale): JsonResponse
    {
        $sale = $this->saleService->applyPromotions($this->findSale($request, $sale));

        return $this->success('Promo berhasil diterapkan', ['sale' => $sale]);
    }

    public function checkout(Request $request, int $sale): JsonResponse
    {
        $validated = $request->validate([
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
        ]);
        $sale = $this->saleService->checkout(
            $this->findSale($request, $sale),
            $request->user(),
            $validated['payments'],
        );

        return $this->success('Checkout berhasil', ['sale' => $sale]);
    }

    public function cancel(Request $request, int $sale): JsonResponse
    {
        $sale = $this->saleService->cancel($this->findSale($request, $sale), $request->user());

        return $this->success('Transaksi berhasil dibatalkan', ['sale' => $sale]);
    }

    private function findSale(Request $request, int $sale): Sale
    {
        $query = $request->user()->currentBusiness()->sales();
        if (! $request->user()->isOwner()) {
            $query->where('branch_id', $request->user()->membership->branch_id);
        }

        return $query->findOrFail($sale);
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
