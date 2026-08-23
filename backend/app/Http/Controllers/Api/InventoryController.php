<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\BranchContext;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $branch = $this->branchContext->operation($request);
        $products = $request->user()->currentBusiness()->products()
            ->where('track_stock', true)
            ->where('type', 'product')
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
            ->get()
            ->map(function (Product $product) use ($branch): array {
                $inventory = $product->inventories->first()
                    ?? $this->inventoryService->ensureInventory($product, $branch->id);

                return $this->inventoryData($product, $inventory);
            });

        if ($request->boolean('low_stock')) {
            $products = $products->where('low_stock', true)->values();
        }

        return $this->success('Daftar inventory berhasil diambil', [
            'inventory' => $products->values(),
        ]);
    }

    public function show(Request $request, int $product): JsonResponse
    {
        $productModel = $this->findProduct($request, $product);
        $inventory = $this->inventoryService->ensureInventory(
            $productModel, $this->branchContext->operation($request)->id,
        );

        return $this->success('Detail inventory berhasil diambil', [
            'inventory' => $this->inventoryData($productModel, $inventory),
        ]);
    }

    public function movements(Request $request, int $product): JsonResponse
    {
        $productModel = $this->findProduct($request, $product);
        $branch = $this->branchContext->operation($request);
        $this->inventoryService->ensureInventory($productModel, $branch->id);
        $movements = $productModel->stockMovements()
            ->where('branch_id', $branch->id)
            ->with('user:id,name,email')
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (StockMovement $movement): array => $this->movementData($movement));

        return $this->success('Riwayat stok berhasil diambil', [
            'movements' => $movements,
        ]);
    }

    public function stockIn(Request $request, int $product): JsonResponse
    {
        $validated = $request->validate($this->changeRules());

        return $this->mutationResponse(
            'Stok masuk berhasil dicatat',
            $this->inventoryService->stockIn(
                $this->findProduct($request, $product),
                $request->user(),
                $validated['quantity'],
                $validated['note'] ?? null,
                $this->branchContext->operation($request)->id,
            ),
        );
    }

    public function stockOut(Request $request, int $product): JsonResponse
    {
        $validated = $request->validate($this->changeRules());

        return $this->mutationResponse(
            'Stok keluar berhasil dicatat',
            $this->inventoryService->stockOut(
                $this->findProduct($request, $product),
                $request->user(),
                $validated['quantity'],
                $validated['note'] ?? null,
                $this->branchContext->operation($request)->id,
            ),
        );
    }

    public function damaged(Request $request, int $product): JsonResponse
    {
        $validated = $request->validate($this->changeRules());

        return $this->mutationResponse(
            'Barang rusak berhasil dicatat',
            $this->inventoryService->damaged(
                $this->findProduct($request, $product),
                $request->user(),
                $validated['quantity'],
                $validated['note'] ?? null,
                $this->branchContext->operation($request)->id,
            ),
        );
    }

    public function lost(Request $request, int $product): JsonResponse
    {
        $validated = $request->validate($this->changeRules());

        return $this->mutationResponse(
            'Barang hilang berhasil dicatat',
            $this->inventoryService->lost(
                $this->findProduct($request, $product),
                $request->user(),
                $validated['quantity'],
                $validated['note'] ?? null,
                $this->branchContext->operation($request)->id,
            ),
        );
    }

    public function adjust(Request $request, int $product): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'min:0', 'decimal:0,3'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->mutationResponse(
            'Penyesuaian stok berhasil dicatat',
            $this->inventoryService->adjust(
                $this->findProduct($request, $product),
                $request->user(),
                $validated['quantity'],
                $validated['note'] ?? null,
                $this->branchContext->operation($request)->id,
            ),
        );
    }

    public function opname(Request $request, int $product): JsonResponse
    {
        $validated = $request->validate([
            'actual_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,3'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->mutationResponse(
            'Stock opname berhasil dicatat',
            $this->inventoryService->opname(
                $this->findProduct($request, $product),
                $request->user(),
                $validated['actual_quantity'],
                $validated['note'] ?? null,
                $this->branchContext->operation($request)->id,
            ),
        );
    }

    private function findProduct(Request $request, int $product): Product
    {
        return $request->user()->currentBusiness()->products()
            ->with('unit')
            ->findOrFail($product);
    }

    private function changeRules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    private function mutationResponse(string $message, array $result): JsonResponse
    {
        $result['inventory']->loadMissing('product.unit');

        return $this->success($message, [
            'inventory' => $this->inventoryData(
                $result['inventory']->product,
                $result['inventory'],
            ),
            'movement' => $this->movementData($result['movement']),
        ]);
    }

    private function inventoryData(Product $product, Inventory $inventory): array
    {
        $minimumStock = $product->minimum_stock;
        $lowStock = $minimumStock !== null
            && (float) $inventory->quantity <= (float) $minimumStock;

        return [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'is_active' => $product->is_active,
            ],
            'unit' => $product->unit ? [
                'id' => $product->unit->id,
                'name' => $product->unit->name,
                'abbreviation' => $product->unit->abbreviation,
            ] : null,
            'quantity' => $inventory->quantity,
            'minimum_stock' => $minimumStock,
            'low_stock' => $lowStock,
            'branch_id' => $inventory->branch_id,
        ];
    }

    private function movementData(StockMovement $movement): array
    {
        return [
            'id' => $movement->id,
            'type' => $movement->type,
            'quantity' => $movement->quantity,
            'quantity_before' => $movement->quantity_before,
            'quantity_after' => $movement->quantity_after,
            'note' => $movement->note,
            'reference_type' => $movement->reference_type,
            'reference_id' => $movement->reference_id,
            'user' => [
                'id' => $movement->user->id,
                'name' => $movement->user->name,
                'email' => $movement->user->email,
            ],
            'created_at' => $movement->created_at,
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
