<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function create(Sale $sale, User $user, array $data): SaleReturn
    {
        return DB::transaction(function () use ($sale, $user, $data): SaleReturn {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['sale' => ['Hanya transaksi completed yang dapat diretur.']]);
            }

            Business::query()->whereKey($sale->business_id)->lockForUpdate()->firstOrFail();
            $prefix = 'RET-'.now()->format('Ymd').'-';
            $sequence = SaleReturn::query()->where('business_id', $sale->business_id)
                ->where('return_number', 'like', $prefix.'%')->count() + 1;
            $saleReturn = SaleReturn::create([
                'business_id' => $sale->business_id,
                'branch_id' => $sale->branch_id,
                'sale_id' => $sale->id,
                'user_id' => $user->id,
                'return_number' => $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                'refund_method' => $data['refund_method'],
                'reason' => $data['reason'] ?? null,
                'status' => 'completed',
            ]);

            $totalRefund = 0;
            $remainingSaleRefund = $this->toCents($sale->grand_total)
                - $this->toCents($sale->returns()->where('status', 'completed')->sum('total_refund'));
            foreach ($data['items'] as $requested) {
                $item = $sale->items()->whereKey($requested['sale_item_id'])
                    ->lockForUpdate()->firstOrFail();
                $returned = ReturnItem::query()->where('sale_item_id', $item->id)
                    ->whereHas('saleReturn', fn ($query) => $query->where('status', 'completed'))
                    ->sum('quantity');
                $remainingQuantity = $this->toMilli($item->quantity) - $this->toMilli($returned);
                $returnQuantity = $this->toMilli($requested['quantity']);
                if ($returnQuantity <= 0 || $returnQuantity > $remainingQuantity) {
                    throw ValidationException::withMessages([
                        'items' => ["Jumlah retur {$item->name} melebihi jumlah yang tersedia."],
                    ]);
                }

                $itemNet = $this->itemNetCents($sale, $item);
                $previousItemRefund = $this->toCents(ReturnItem::query()
                    ->where('sale_item_id', $item->id)
                    ->whereHas('saleReturn', fn ($query) => $query->where('status', 'completed'))
                    ->sum('refund_amount'));
                $refund = $item->item_type === 'bonus' ? 0 : intdiv(
                    ($itemNet * $returnQuantity) + intdiv($this->toMilli($item->quantity), 2),
                    $this->toMilli($item->quantity),
                );
                $refund = min($refund, max(0, $itemNet - $previousItemRefund), max(0, $remainingSaleRefund));
                $remainingSaleRefund -= $refund;
                $totalRefund += $refund;

                $returnItem = $saleReturn->items()->create([
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $this->fromMilli($returnQuantity),
                    'refund_amount' => $this->fromCents($refund),
                    'restock' => (bool) ($requested['restock'] ?? false),
                    'condition' => $requested['condition'] ?? null,
                ]);

                if ($returnItem->restock && $item->product_id) {
                    $product = Product::query()->where('business_id', $sale->business_id)
                        ->find($item->product_id);
                    if ($product?->track_stock) {
                        $this->inventoryService->returned(
                            $product, $user, $returnItem->quantity, $saleReturn->id, $sale->branch_id,
                        );
                    }
                }
            }

            $saleReturn->update(['total_refund' => $this->fromCents($totalRefund)]);

            $this->activityLogger->log(
                $user, 'return_completed', $saleReturn,
                "Retur {$saleReturn->return_number} selesai",
                ['total_refund' => $saleReturn->total_refund], $sale->branch_id,
            );

            return $this->load($saleReturn->fresh());
        });
    }

    public function void(Sale $sale, User $user, string $reason): Sale
    {
        return DB::transaction(function () use ($sale, $user, $reason): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['sale' => ['Hanya transaksi completed yang dapat di-void.']]);
            }
            if ($sale->returns()->where('status', 'completed')->exists()) {
                throw ValidationException::withMessages(['sale' => ['Transaksi yang sudah diretur tidak dapat di-void.']]);
            }

            $items = $sale->items()->whereNotNull('product_id')->orderBy('product_id')->lockForUpdate()->get();
            foreach ($items as $item) {
                $product = Product::query()->where('business_id', $sale->business_id)->find($item->product_id);
                if ($product?->track_stock) {
                    $this->inventoryService->voided(
                        $product, $user, $item->quantity, $sale->id, $sale->branch_id,
                    );
                }
            }
            $sale->update([
                'status' => 'voided',
                'void_reason' => $reason,
                'voided_at' => now(),
            ]);

            $this->activityLogger->log(
                $user, 'sale_voided', $sale, "Transaksi {$sale->invoice_number} di-void",
                ['reason' => $reason], $sale->branch_id,
            );

            return $sale->fresh()->load(['business:id,name,address,phone', 'user:id,name,email', 'items', 'payments']);
        });
    }

    public function load(SaleReturn $saleReturn): SaleReturn
    {
        return $saleReturn->load(['user:id,name,email', 'items.saleItem']);
    }

    private function itemNetCents(Sale $sale, SaleItem $item): int
    {
        if ($item->item_type === 'bonus' || $this->toCents($sale->subtotal) === 0) {
            return 0;
        }

        return intdiv(
            ($this->toCents($item->line_total) * $this->toCents($sale->grand_total))
                + intdiv($this->toCents($sale->subtotal), 2),
            $this->toCents($sale->subtotal),
        );
    }

    private function toMilli(mixed $value): int
    {
        return $this->scaled($value, 3);
    }

    private function toCents(mixed $value): int
    {
        return $this->scaled($value, 2);
    }

    private function scaled(mixed $value, int $scale): int
    {
        $value = trim((string) $value);
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '+-'), 2), 2, '');
        $result = ((int) $whole * (10 ** $scale))
            + (int) str_pad(substr($fraction, 0, $scale), $scale, '0');

        return str_starts_with($value, '-') ? -$result : $result;
    }

    private function fromMilli(int $value): string
    {
        return $this->unscaled($value, 3);
    }

    private function fromCents(int $value): string
    {
        return $this->unscaled($value, 2);
    }

    private function unscaled(int $value, int $scale): string
    {
        $factor = 10 ** $scale;

        return ($value < 0 ? '-' : '').intdiv(abs($value), $factor).'.'
            .str_pad((string) (abs($value) % $factor), $scale, '0', STR_PAD_LEFT);
    }
}
