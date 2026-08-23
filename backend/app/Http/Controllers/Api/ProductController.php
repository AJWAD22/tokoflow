<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $products = $business->products()
            ->with(['category', 'unit'])
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', $search)
                        ->orWhere('sku', 'like', $search)
                        ->orWhere('barcode', 'like', $search);
                });
            })
            ->when($request->filled('category_id'), function (Builder $query) use ($request): void {
                $query->where('category_id', $request->integer('category_id'));
            })
            ->when($request->filled('type'), function (Builder $query) use ($request): void {
                $query->where('type', $request->string('type'));
            })
            ->when($request->has('active'), function (Builder $query) use ($request): void {
                $query->where('is_active', $request->boolean('active'));
            })
            ->orderBy('name')
            ->get();

        return $this->success('Daftar produk berhasil diambil', ['products' => $products]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $validated = $request->validate($this->rules($business->id));
        $validated = $this->normalizeStockConfiguration($validated);

        $product = DB::transaction(function () use ($business, $validated) {
            $product = $business->products()->create($validated);

            if ($product->track_stock) {
                $now = now();
                $business->branches()->where('is_active', true)->select('id')->each(
                    fn ($branch) => Inventory::query()->insertOrIgnore([
                        'business_id' => $business->id, 'branch_id' => $branch->id,
                        'product_id' => $product->id, 'quantity' => '0.000',
                        'created_at' => $now, 'updated_at' => $now,
                    ]),
                );
            }

            return $product->load(['category', 'unit']);
        });
        $this->activityLogger->log($request->user(), 'product_created', $product, "Produk {$product->name} dibuat");

        return $this->success('Produk berhasil dibuat', ['product' => $product], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $product = $request->user()->currentBusiness()->products()
            ->with(['category', 'unit'])
            ->findOrFail($id);

        return $this->success('Produk berhasil diambil', ['product' => $product]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $product = $business->products()->findOrFail($id);
        $validated = $request->validate($this->rules($business->id, $product->id, true));

        $type = $validated['type'] ?? $product->type;
        $trackStock = array_key_exists('track_stock', $validated)
            ? $validated['track_stock']
            : $product->track_stock;
        $validated = $this->normalizeStockConfiguration($validated, $type, $trackStock);

        if ($product->track_stock && ! $validated['track_stock']) {
            if ($product->inventories()->where('quantity', '!=', 0)->exists()) {
                throw ValidationException::withMessages([
                    'track_stock' => [
                        'Stok harus 0 sebelum pelacakan inventory dapat dimatikan.',
                    ],
                ]);
            }
        }

        DB::transaction(function () use ($product, $validated, $business): void {
            $product->update($validated);

            if ($product->track_stock) {
                $now = now();
                $business->branches()->where('is_active', true)->select('id')->each(
                    fn ($branch) => Inventory::query()->insertOrIgnore([
                        'business_id' => $business->id, 'branch_id' => $branch->id,
                        'product_id' => $product->id, 'quantity' => '0.000',
                        'created_at' => $now, 'updated_at' => $now,
                    ]),
                );
            }
        });
        $this->activityLogger->log($request->user(), 'product_updated', $product, "Produk {$product->name} diperbarui");

        return $this->success('Produk berhasil diperbarui', [
            'product' => $product->fresh()->load(['category', 'unit']),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $product = $request->user()->currentBusiness()->products()->findOrFail($id);
        $product->update(['is_active' => false]);

        return $this->success('Produk berhasil dinonaktifkan');
    }

    public function findByBarcode(Request $request, string $barcode): JsonResponse
    {
        $product = $request->user()->currentBusiness()->products()
            ->with(['category', 'unit'])
            ->where('barcode', $barcode)
            ->first();

        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Produk dengan barcode tersebut tidak ditemukan',
            ], 404);
        }

        return $this->success('Produk barcode berhasil ditemukan', ['product' => $product]);
    }

    private function rules(int $businessId, ?int $productId = null, bool $updating = false): array
    {
        $presence = $updating ? 'sometimes' : 'required';

        return [
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId),
            ],
            'unit_id' => [
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where('business_id', $businessId),
            ],
            'name' => [$presence, 'string', 'max:255'],
            'sku' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('products', 'sku')
                    ->where('business_id', $businessId)
                    ->ignore($productId),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('products', 'barcode')
                    ->where('business_id', $businessId)
                    ->ignore($productId),
            ],
            'type' => [$presence, Rule::in(['product', 'service'])],
            'cost_price' => [$presence, 'numeric', 'min:0'],
            'selling_price' => [$presence, 'numeric', 'min:0'],
            'track_stock' => ['sometimes', 'boolean'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string'],
        ];
    }

    private function normalizeStockConfiguration(
        array $data,
        ?string $type = null,
        ?bool $trackStock = null,
    ): array {
        $type ??= $data['type'];
        $trackStock ??= (bool) ($data['track_stock'] ?? false);
        $trackStock = $type === 'product' && $trackStock;

        $data['track_stock'] = $trackStock;
        if (! $trackStock) {
            $data['minimum_stock'] = null;
        }

        return $data;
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
