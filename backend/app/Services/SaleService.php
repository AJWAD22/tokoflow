<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function create(User $user, ?string $note = null, ?int $branchId = null): Sale
    {
        $business = $user->currentBusiness();
        $branchId ??= $business->branches()->where('is_active', true)->orderBy('id')->value('id');

        return DB::transaction(function () use ($business, $user, $note, $branchId): Sale {
            Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            $prefix = 'INV-'.now()->format('Ymd').'-';
            $sequence = Sale::query()
                ->where('business_id', $business->id)
                ->where('invoice_number', 'like', $prefix.'%')
                ->count() + 1;

            $sale = Sale::create([
                'business_id' => $business->id,
                'branch_id' => $branchId,
                'user_id' => $user->id,
                'invoice_number' => $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                'note' => $note,
            ]);

            return $this->load($sale->fresh());
        });
    }

    public function addItem(Sale $sale, User $user, array $data): Sale
    {
        return DB::transaction(function () use ($sale, $user, $data): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($sale);

            if (! empty($data['product_id'])) {
                $this->addProduct($sale, $user, $data);
            } else {
                $this->addManual($sale, $data);
            }

            return $this->recalculate($sale);
        });
    }

    public function updateItem(Sale $sale, SaleItem $item, User $user, array $data): Sale
    {
        return DB::transaction(function () use ($sale, $item, $user, $data): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($sale);
            $item = $sale->items()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('unit_price', $data) && ! $user->hasPermission('sales.change_price')) {
                throw ValidationException::withMessages([
                    'unit_price' => ['Permission sales.change_price diperlukan untuk mengubah harga.'],
                ]);
            }

            $hasDiscount = array_key_exists('discount_type', $data)
                || array_key_exists('discount_value', $data);
            if ($hasDiscount && ! $user->hasPermission('sales.discount')) {
                throw ValidationException::withMessages([
                    'discount_value' => ['Permission sales.discount diperlukan.'],
                ]);
            }

            $quantity = $data['quantity'] ?? $item->quantity;
            if ($item->product_id) {
                $product = Product::query()
                    ->where('business_id', $sale->business_id)
                    ->findOrFail($item->product_id);
                $otherQuantity = $sale->items()->where('product_id', $product->id)
                    ->whereKeyNot($item->id)->sum('quantity');
                $this->ensureStockAvailable(
                    $product,
                    $this->fromMilli($this->toMilli($otherQuantity) + $this->toMilli($quantity)),
                    $sale->branch_id,
                );
            }

            $unitPrice = $data['unit_price'] ?? $item->unit_price;
            $base = $this->lineBase($quantity, $unitPrice);
            $discount = $hasDiscount
                ? $this->discountAmount($base, $data['discount_type'], $data['discount_value'])
                : $this->toCents($item->discount_amount);
            if ($discount > $base) {
                throw ValidationException::withMessages([
                    'discount_value' => ['Diskon tidak boleh melebihi nilai item.'],
                ]);
            }
            if ($item->item_type === 'bonus') {
                $discount = $base;
            }

            $item->update([
                'quantity' => $this->quantity($quantity),
                'unit_price' => array_key_exists('unit_price', $data) && $item->item_type !== 'bonus'
                    ? $this->money($data['unit_price'])
                    : $item->unit_price,
                'note' => array_key_exists('note', $data) ? $data['note'] : $item->note,
                'discount_amount' => $this->fromCents($discount),
                'line_total' => $this->fromCents($base - $discount),
            ]);

            return $this->recalculate($sale);
        });
    }

    public function deleteItem(Sale $sale, SaleItem $item): Sale
    {
        return DB::transaction(function () use ($sale, $item): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($sale);
            $sale->items()->whereKey($item->id)->delete();

            return $this->recalculate($sale);
        });
    }

    public function updateSale(Sale $sale, array $data): Sale
    {
        $this->ensureEditable($sale);
        $updates = [];

        if (array_key_exists('note', $data)) {
            $updates['note'] = $data['note'];
        }

        if (($data['status'] ?? null) === 'draft' && $sale->status === 'held') {
            $updates['status'] = 'draft';
            $updates['held_at'] = null;
        }

        $sale->update($updates);

        return $this->load($sale->fresh());
    }

    public function hold(Sale $sale): Sale
    {
        $this->ensureEditable($sale);
        $sale->update(['status' => 'held', 'held_at' => now()]);

        return $this->load($sale->fresh());
    }

    public function cancel(Sale $sale, User $user): Sale
    {
        $this->ensureEditable($sale);
        $sale->update(['status' => 'cancelled']);
        $this->activityLogger->log(
            $user, 'sale_cancelled', $sale, "Transaksi {$sale->invoice_number} dibatalkan",
            [], $sale->branch_id,
        );

        return $this->load($sale->fresh());
    }

    public function discountSale(Sale $sale, string $type, mixed $value): Sale
    {
        return DB::transaction(function () use ($sale, $type, $value): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($sale);
            $sale = $this->recalculate($sale);
            $discount = $this->discountAmount(
                $this->toCents($sale->subtotal),
                $type,
                $value,
            );
            $sale->update([
                'promotion_id' => null,
                'discount_total' => $this->fromCents($discount),
                'grand_total' => $this->fromCents($this->toCents($sale->subtotal) - $discount),
            ]);

            return $this->load($sale->fresh());
        });
    }

    public function addBonus(Sale $sale, array $data, ?Promotion $promotion = null): Sale
    {
        return DB::transaction(function () use ($sale, $data, $promotion): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($sale);
            $product = Product::query()
                ->where('business_id', $sale->business_id)
                ->where('is_active', true)
                ->findOrFail($data['product_id']);
            $quantity = $data['quantity'];
            $cartQuantity = $sale->items()->where('product_id', $product->id)->sum('quantity');
            $this->ensureStockAvailable(
                $product,
                $this->fromMilli($this->toMilli($cartQuantity) + $this->toMilli($quantity)),
                $sale->branch_id,
            );
            $base = $this->lineBase($quantity, $product->selling_price);
            $sale->items()->create([
                'product_id' => $product->id,
                'promotion_id' => $promotion?->id,
                'item_type' => 'bonus',
                'name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $this->quantity($quantity),
                'unit_price' => $product->selling_price,
                'cost_price' => $product->cost_price,
                'discount_amount' => $this->fromCents($base),
                'line_total' => '0.00',
                'note' => $data['note'] ?? 'Bonus pelanggan',
            ]);

            return $this->recalculate($sale);
        });
    }

    public function applyPromotions(Sale $sale): Sale
    {
        return DB::transaction(function () use ($sale): Sale {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($sale);
            foreach ($sale->items()->whereNotNull('promotion_id')->get() as $item) {
                if ($item->item_type === 'bonus') {
                    $item->delete();
                } else {
                    $item->update([
                        'promotion_id' => null,
                        'discount_amount' => '0.00',
                        'line_total' => $this->lineTotal($item->quantity, $item->unit_price),
                    ]);
                }
            }
            $sale->update(['promotion_id' => null, 'discount_total' => '0.00']);
            $sale = $this->recalculate($sale);

            $promotions = Promotion::query()
                ->where('business_id', $sale->business_id)
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->orderBy('id')->get();

            foreach ($promotions as $promotion) {
                if ($this->applyPromotion($sale, $promotion)) {
                    return $this->recalculate($sale->fresh());
                }
            }

            throw ValidationException::withMessages([
                'promotion' => ['Tidak ada promo aktif yang memenuhi syarat.'],
            ]);
        });
    }

    public function checkout(Sale $sale, User $user, array $payments): Sale
    {
        return DB::transaction(function () use ($sale, $user, $payments): Sale {
            $sale = Sale::query()
                ->where('business_id', $sale->business_id)
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->ensureEditable($sale);

            $items = $sale->items()->orderBy('product_id')->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Transaksi harus memiliki minimal satu item.'],
                ]);
            }

            $sale = $this->recalculate($sale);
            $grandTotal = $this->toCents($sale->grand_total);
            $paid = collect($payments)->sum(fn (array $payment): int => $this->toCents($payment['amount']));

            if ($paid < $grandTotal) {
                throw ValidationException::withMessages([
                    'payments' => ['Jumlah pembayaran harus mencukupi total transaksi.'],
                ]);
            }

            foreach ($items->whereNotNull('product_id') as $item) {
                $product = Product::query()
                    ->where('business_id', $sale->business_id)
                    ->find($item->product_id);
                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => ["Produk {$item->name} tidak lagi aktif."],
                    ]);
                }

                if ($product->track_stock) {
                    $this->inventoryService->sale(
                        $product, $user, $item->quantity, $sale->id, $sale->branch_id,
                    );
                }
            }

            foreach ($payments as $payment) {
                $sale->payments()->create([
                    'method' => $payment['method'],
                    'amount' => $this->money($payment['amount']),
                    'reference' => $payment['reference'] ?? null,
                ]);
            }

            $sale->update([
                'status' => 'completed',
                'paid_amount' => $this->fromCents($paid),
                'change_amount' => $this->fromCents($paid - $grandTotal),
                'payment_status' => 'paid',
                'completed_at' => now(),
            ]);

            $this->activityLogger->log(
                $user, 'sale_completed', $sale, "Transaksi {$sale->invoice_number} selesai",
                ['grand_total' => $sale->grand_total], $sale->branch_id,
            );

            return $this->load($sale->fresh());
        });
    }

    public function load(Sale $sale): Sale
    {
        return $sale->load([
            'business:id,name,address,phone', 'branch:id,name,code', 'user:id,name,email',
            'items', 'payments', 'promotion:id,name,type', 'returns',
        ]);
    }

    private function addProduct(Sale $sale, User $user, array $data): void
    {
        $product = Product::query()
            ->where('business_id', $sale->business_id)
            ->where('is_active', true)
            ->findOrFail($data['product_id']);
        $quantity = $data['quantity'] ?? 1;
        $existing = $sale->items()->where('product_id', $product->id)
            ->where('item_type', '!=', 'bonus')->first();
        $cartQuantity = $sale->items()->where('product_id', $product->id)->sum('quantity');
        $this->ensureStockAvailable(
            $product,
            $this->fromMilli($this->toMilli($cartQuantity) + $this->toMilli($quantity)),
            $sale->branch_id,
        );
        if ($existing) {
            $quantity = $this->fromMilli(
                $this->toMilli($existing->quantity) + $this->toMilli($quantity),
            );
        }

        $unitPrice = $product->selling_price;
        if (array_key_exists('unit_price', $data)) {
            if (! $user->hasPermission('sales.change_price')) {
                throw ValidationException::withMessages([
                    'unit_price' => ['Permission sales.change_price diperlukan untuk mengubah harga.'],
                ]);
            }
            $unitPrice = $data['unit_price'];
        }

        if ($existing) {
            $existing->update([
                'quantity' => $this->quantity($quantity),
                'unit_price' => $this->money($unitPrice),
                'discount_amount' => '0.00',
                'line_total' => $this->lineTotal($quantity, $unitPrice),
                'note' => $data['note'] ?? $existing->note,
            ]);

            return;
        }

        $sale->items()->create([
            'product_id' => $product->id,
            'item_type' => $product->type,
            'name' => $product->name,
            'sku' => $product->sku,
            'quantity' => $this->quantity($quantity),
            'unit_price' => $this->money($unitPrice),
            'cost_price' => $product->cost_price,
            'discount_amount' => '0.00',
            'line_total' => $this->lineTotal($quantity, $unitPrice),
            'note' => $data['note'] ?? null,
        ]);
    }

    private function addManual(Sale $sale, array $data): void
    {
        $sale->items()->create([
            'product_id' => null,
            'item_type' => 'manual',
            'name' => $data['name'],
            'sku' => null,
            'quantity' => $this->quantity($data['quantity'] ?? 1),
            'unit_price' => $this->money($data['unit_price']),
            'cost_price' => null,
            'discount_amount' => '0.00',
            'line_total' => $this->lineTotal($data['quantity'] ?? 1, $data['unit_price']),
            'note' => $data['note'] ?? null,
        ]);
    }

    private function ensureStockAvailable(Product $product, mixed $quantity, ?int $branchId): void
    {
        if (! $product->track_stock) {
            return;
        }

        $inventory = $this->inventoryService->ensureInventory($product, $branchId);
        if ($this->toMilli($quantity) > $this->toMilli($inventory->quantity)) {
            throw ValidationException::withMessages([
                'quantity' => ["Stok {$product->name} tidak mencukupi."],
            ]);
        }
    }

    private function recalculate(Sale $sale): Sale
    {
        $subtotal = $sale->items()->get()->sum(
            fn (SaleItem $item): int => $this->toCents($item->line_total),
        );
        $discount = min($this->toCents($sale->discount_total), $subtotal);
        $sale->update([
            'subtotal' => $this->fromCents($subtotal),
            'discount_total' => $this->fromCents($discount),
            'grand_total' => $this->fromCents($subtotal - $discount),
        ]);

        return $this->load($sale->fresh());
    }

    private function ensureEditable(Sale $sale): void
    {
        if (! in_array($sale->status, ['draft', 'held'], true)) {
            throw ValidationException::withMessages([
                'sale' => ['Transaksi completed, cancelled, atau voided tidak dapat diubah.'],
            ]);
        }
    }

    private function lineTotal(mixed $quantity, mixed $unitPrice, mixed $discount = 0): string
    {
        $base = $this->lineBase($quantity, $unitPrice);

        return $this->fromCents(max(0, $base - $this->toCents($discount)));
    }

    private function lineBase(mixed $quantity, mixed $unitPrice): int
    {
        return intdiv(($this->toMilli($quantity) * $this->toCents($unitPrice)) + 500, 1000);
    }

    private function discountAmount(int $base, string $type, mixed $value): int
    {
        $valueCents = $this->toCents($value);
        $discount = $type === 'percent'
            ? intdiv(($base * $valueCents) + 5000, 10000)
            : $valueCents;
        if ($discount < 0 || $discount > $base) {
            throw ValidationException::withMessages([
                'discount_value' => ['Diskon harus antara 0 dan nilai transaksi.'],
            ]);
        }

        return $discount;
    }

    private function applyPromotion(Sale $sale, Promotion $promotion): bool
    {
        if ($promotion->type === 'item_discount') {
            $items = $sale->items()->where('product_id', $promotion->product_id)
                ->where('item_type', '!=', 'bonus')->get();
            if ($items->isEmpty()) {
                return false;
            }
            foreach ($items as $item) {
                $base = $this->lineBase($item->quantity, $item->unit_price);
                $discount = $this->discountAmount($base, $promotion->discount_type, $promotion->discount_value);
                $item->update([
                    'promotion_id' => $promotion->id,
                    'discount_amount' => $this->fromCents($discount),
                    'line_total' => $this->fromCents($base - $discount),
                ]);
            }
        } elseif ($promotion->type === 'transaction_discount') {
            if ($this->toCents($sale->subtotal) < $this->toCents($promotion->minimum_total ?? 0)) {
                return false;
            }
            $discount = $this->discountAmount(
                $this->toCents($sale->subtotal), $promotion->discount_type, $promotion->discount_value,
            );
            $sale->update(['discount_total' => $this->fromCents($discount)]);
        } else {
            $bought = $sale->items()->where('product_id', $promotion->product_id)
                ->where('item_type', '!=', 'bonus')->sum('quantity');
            $times = intdiv($this->toMilli($bought), $this->toMilli($promotion->buy_quantity));
            if ($times < 1 || ! $promotion->bonus_product_id) {
                return false;
            }
            $quantity = $this->fromMilli($times * $this->toMilli($promotion->bonus_quantity));
            $this->addBonus($sale, [
                'product_id' => $promotion->bonus_product_id,
                'quantity' => $quantity,
                'note' => 'Promo '.$promotion->name,
            ], $promotion);
        }
        $sale->update(['promotion_id' => $promotion->id]);

        return true;
    }

    private function quantity(mixed $value): string
    {
        return $this->fromMilli($this->toMilli($value));
    }

    private function money(mixed $value): string
    {
        return $this->fromCents($this->toCents($value));
    }

    private function toMilli(mixed $value): int
    {
        return $this->toScaledInteger($value, 3);
    }

    private function toCents(mixed $value): int
    {
        return $this->toScaledInteger($value, 2);
    }

    private function toScaledInteger(mixed $value, int $scale): int
    {
        $value = trim((string) $value);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');
        $scaled = ((int) $whole * (10 ** $scale)) + (int) $fraction;

        return $negative ? -$scaled : $scaled;
    }

    private function fromMilli(int $value): string
    {
        return $this->fromScaledInteger($value, 3);
    }

    private function fromCents(int $value): string
    {
        return $this->fromScaledInteger($value, 2);
    }

    private function fromScaledInteger(int $value, int $scale): string
    {
        $sign = $value < 0 ? '-' : '';
        $absolute = abs($value);
        $factor = 10 ** $scale;

        return $sign.intdiv($absolute, $factor).'.'.str_pad(
            (string) ($absolute % $factor),
            $scale,
            '0',
            STR_PAD_LEFT,
        );
    }
}
