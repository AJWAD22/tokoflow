<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function ensureInventory(Product $product, ?int $branchId = null): Inventory
    {
        $this->ensureTrackable($product);
        $branchId ??= $this->defaultBranchId($product);

        Inventory::query()->insertOrIgnore([
            'business_id' => $product->business_id,
            'branch_id' => $branchId,
            'product_id' => $product->id,
            'quantity' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Inventory::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->firstOrFail();
    }

    public function stockIn(Product $product, User $user, mixed $quantity, ?string $note, ?int $branchId = null): array
    {
        return $this->applyDelta(
            $product,
            $user,
            'stock_in',
            $this->toMilli($quantity),
            $note,
            branchId: $branchId,
        );
    }

    public function stockOut(Product $product, User $user, mixed $quantity, ?string $note, ?int $branchId = null): array
    {
        return $this->applyDelta(
            $product,
            $user,
            'stock_out',
            -$this->toMilli($quantity),
            $note,
            branchId: $branchId,
        );
    }

    public function damaged(Product $product, User $user, mixed $quantity, ?string $note, ?int $branchId = null): array
    {
        return $this->applyDelta(
            $product,
            $user,
            'damaged',
            -$this->toMilli($quantity),
            $note,
            branchId: $branchId,
        );
    }

    public function lost(Product $product, User $user, mixed $quantity, ?string $note, ?int $branchId = null): array
    {
        return $this->applyDelta(
            $product,
            $user,
            'lost',
            -$this->toMilli($quantity),
            $note,
            branchId: $branchId,
        );
    }

    public function adjust(Product $product, User $user, mixed $quantity, ?string $note, ?int $branchId = null): array
    {
        return $this->setQuantity($product, $user, 'adjustment', $quantity, $note, $branchId);
    }

    public function opname(Product $product, User $user, mixed $quantity, ?string $note, ?int $branchId = null): array
    {
        return $this->setQuantity($product, $user, 'stock_opname', $quantity, $note, $branchId);
    }

    public function sale(Product $product, User $user, mixed $quantity, int $saleId, ?int $branchId = null): array
    {
        return $this->applyDelta(
            $product,
            $user,
            'sale',
            -$this->toMilli($quantity),
            'Penjualan',
            'sale',
            $saleId,
            $branchId,
        );
    }

    public function returned(Product $product, User $user, mixed $quantity, int $returnId, ?int $branchId = null): array
    {
        return $this->applyDelta(
            $product, $user, 'return', $this->toMilli($quantity),
            'Retur penjualan', 'return', $returnId, $branchId,
        );
    }

    public function voided(Product $product, User $user, mixed $quantity, int $saleId, ?int $branchId = null): array
    {
        return $this->applyDelta(
            $product, $user, 'void', $this->toMilli($quantity),
            'Void transaksi', 'sale', $saleId, $branchId,
        );
    }

    private function applyDelta(
        Product $product,
        User $user,
        string $type,
        int $delta,
        ?string $note,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $branchId = null,
    ): array {
        $this->ensureTrackable($product);

        return DB::transaction(function () use (
            $product,
            $user,
            $type,
            $delta,
            $note,
            $referenceType,
            $referenceId,
            $branchId,
        ): array {
            $inventory = $this->lockedInventory($product, $branchId);
            $before = $this->toMilli($inventory->quantity);
            $after = $before + $delta;

            if ($after < 0) {
                throw ValidationException::withMessages([
                    'quantity' => ['Stok tidak mencukupi untuk operasi ini.'],
                ]);
            }

            return $this->persistMovement(
                $inventory,
                $product,
                $user,
                $type,
                $delta,
                $before,
                $after,
                $note,
                $referenceType,
                $referenceId,
            );
        });
    }

    private function setQuantity(
        Product $product,
        User $user,
        string $type,
        mixed $quantity,
        ?string $note,
        ?int $branchId,
    ): array {
        $this->ensureTrackable($product);
        $target = $this->toMilli($quantity);

        return DB::transaction(function () use ($product, $user, $type, $target, $note, $branchId): array {
            $inventory = $this->lockedInventory($product, $branchId);
            $before = $this->toMilli($inventory->quantity);

            return $this->persistMovement(
                $inventory,
                $product,
                $user,
                $type,
                $target - $before,
                $before,
                $target,
                $note,
            );
        });
    }

    private function lockedInventory(Product $product, ?int $branchId): Inventory
    {
        $branchId ??= $this->defaultBranchId($product);
        Inventory::query()->insertOrIgnore([
            'business_id' => $product->business_id,
            'branch_id' => $branchId,
            'product_id' => $product->id,
            'quantity' => '0.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Inventory::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function persistMovement(
        Inventory $inventory,
        Product $product,
        User $user,
        string $type,
        int $delta,
        int $before,
        int $after,
        ?string $note,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): array {
        $inventory->update(['quantity' => $this->fromMilli($after)]);

        $movement = StockMovement::create([
            'business_id' => $product->business_id,
            'branch_id' => $inventory->branch_id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'type' => $type,
            'quantity' => $this->fromMilli($delta),
            'quantity_before' => $this->fromMilli($before),
            'quantity_after' => $this->fromMilli($after),
            'note' => $note,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
        ])->load('user:id,name,email');

        $action = match ($type) {
            'stock_in' => 'stock_in',
            'stock_out' => 'stock_out',
            'adjustment' => 'stock_adjustment',
            'stock_opname' => 'stock_opname',
            'damaged' => 'stock_damaged',
            'lost' => 'stock_lost',
            default => null,
        };
        if ($action) {
            $this->activityLogger->log(
                $user, $action, $product,
                "Stok {$product->name} berubah dari {$inventory->getRawOriginal('quantity')} menjadi {$inventory->quantity}",
                ['quantity_change' => $this->fromMilli($delta)],
                $inventory->branch_id,
            );
        }

        return [
            'inventory' => $inventory->fresh(),
            'movement' => $movement,
        ];
    }

    private function ensureTrackable(Product $product): void
    {
        if (! $product->track_stock || $product->type === 'service') {
            throw ValidationException::withMessages([
                'product' => ['Produk tidak melacak inventory.'],
            ]);
        }
    }

    private function defaultBranchId(Product $product): int
    {
        return $product->business->branches()->where('is_active', true)->orderBy('id')->value('id')
            ?? throw ValidationException::withMessages(['branch' => ['Business tidak memiliki cabang aktif.']]);
    }

    private function toMilli(mixed $quantity): int
    {
        $value = trim((string) $quantity);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, 3), 3, '0');
        $milli = ((int) $whole * 1000) + (int) $fraction;

        return $negative ? -$milli : $milli;
    }

    private function fromMilli(int $quantity): string
    {
        $sign = $quantity < 0 ? '-' : '';
        $absolute = abs($quantity);

        return $sign.intdiv($absolute, 1000).'.'.str_pad(
            (string) ($absolute % 1000),
            3,
            '0',
            STR_PAD_LEFT,
        );
    }
}
