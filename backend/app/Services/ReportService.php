<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Expense;
use App\Models\Inventory;
use App\Models\Sale;
use App\Models\SaleReturn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportService
{
    public function range(array $filters): array
    {
        if (! empty($filters['date_from'])) {
            return [
                CarbonImmutable::parse($filters['date_from'])->startOfDay(),
                CarbonImmutable::parse($filters['date_to'] ?? $filters['date_from'])->endOfDay(),
            ];
        }

        $now = CarbonImmutable::now();

        return match ($filters['period'] ?? 'today') {
            'week' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            'month' => [$now->startOfMonth(), $now->endOfDay()],
            default => [$now->startOfDay(), $now->endOfDay()],
        };
    }

    public function dashboard(Business $business, ?int $branchId, array $filters, bool $showProfit): array
    {
        [$from, $to] = $this->range($filters);
        $sales = $this->sales($business, $branchId, $from, $to);
        $returns = $this->returns($business, $branchId, $from, $to);
        $expenses = $this->expenses($business, $branchId, $from, $to);
        $profit = $this->profitFrom($sales, $returns, $expenses);
        $inventory = $this->inventory($business, $branchId);

        $data = [
            'period' => ['date_from' => $from->toDateString(), 'date_to' => $to->toDateString()],
            'sales_total' => $this->money($sales->sum('grand_total')),
            'sales_count' => $sales->count(),
            'expenses_total' => $this->money($expenses->sum('amount')),
            'returns_total' => $this->money($returns->sum('total_refund')),
            'net_summary' => $this->money($sales->sum('grand_total') - $returns->sum('total_refund') - $expenses->sum('amount')),
            'low_stock_count' => $inventory->filter(fn (Inventory $i) => $i->product->minimum_stock !== null && (float) $i->quantity <= (float) $i->product->minimum_stock)->count(),
            'payment_methods' => $this->payments($sales),
        ];
        if ($showProfit) {
            $data['gross_profit'] = $profit['gross_profit'];
            $data['profit_label'] = 'Laba Kotor / Perkiraan Laba';
        }

        return $data;
    }

    public function salesReport(Business $business, ?int $branchId, array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $sales = $this->sales($business, $branchId, $from, $to);
        $returns = $this->returns($business, $branchId, $from, $to);
        $total = (float) $sales->sum('grand_total');
        $discount = $sales->sum(fn (Sale $sale) => (float) $sale->discount_total + $sale->items->where('item_type', '!=', 'bonus')->sum('discount_amount'));
        $bonusCost = $sales->sum(fn (Sale $sale) => $sale->items->where('item_type', 'bonus')->sum(fn ($item) => (float) $item->quantity * (float) $item->cost_price));

        return [
            'date_from' => $from->toDateString(), 'date_to' => $to->toDateString(),
            'sales_total' => $this->money($total), 'sales_count' => $sales->count(),
            'average_transaction' => $this->money($sales->count() ? $total / $sales->count() : 0),
            'total_discount' => $this->money($discount), 'total_bonus_cost' => $this->money($bonusCost),
            'total_refund' => $this->money($returns->sum('total_refund')),
            'daily' => $sales->groupBy(fn (Sale $sale) => $sale->completed_at->toDateString())->map(fn ($rows, $date) => [
                'date' => $date, 'total' => $this->money($rows->sum('grand_total')), 'count' => $rows->count(),
            ])->values(),
            'payment_methods' => $this->payments($sales),
        ];
    }

    public function profitReport(Business $business, ?int $branchId, array $filters): array
    {
        [$from, $to] = $this->range($filters);

        return [
            ...$this->profitFrom(
                $this->sales($business, $branchId, $from, $to),
                $this->returns($business, $branchId, $from, $to),
                $this->expenses($business, $branchId, $from, $to),
            ),
            'date_from' => $from->toDateString(), 'date_to' => $to->toDateString(),
            'definition' => 'Laporan manajemen sederhana. HPP memakai snapshot sale_items.cost_price saat transaksi, bukan modal produk saat ini.',
        ];
    }

    public function productReport(Business $business, ?int $branchId, array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $sales = $this->sales($business, $branchId, $from, $to);
        $returns = $this->returns($business, $branchId, $from, $to);
        $items = $sales->flatMap->items->whereNotNull('product_id');
        $returned = $returns->flatMap->items->whereNotNull('product_id')->groupBy('product_id');
        $rows = $items->groupBy('product_id')->map(function ($group, $productId) use ($returned): array {
            $first = $group->first();

            return [
                'product_id' => (int) $productId, 'name' => $first->name,
                'quantity_sold' => (float) $group->where('item_type', '!=', 'bonus')->sum('quantity'),
                'revenue' => $this->money($group->sum('line_total')),
                'bonus_quantity' => (float) $group->where('item_type', 'bonus')->sum('quantity'),
                'returned_quantity' => (float) ($returned->get($productId)?->sum('quantity') ?? 0),
            ];
        })->values();

        return [
            'best_sellers' => $rows->sortByDesc('quantity_sold')->take(20)->values(),
            'top_revenue' => $rows->sortByDesc(fn ($row) => (float) $row['revenue'])->take(20)->values(),
        ];
    }

    public function inventoryReport(Business $business, ?int $branchId): array
    {
        $inventory = $this->inventory($business, $branchId);
        $low = $inventory->filter(fn (Inventory $i) => $i->product->minimum_stock !== null && (float) $i->quantity <= (float) $i->product->minimum_stock);
        $out = $inventory->where('quantity', '<=', 0);
        $item = fn (Inventory $i) => ['product_id' => $i->product_id, 'name' => $i->product->name, 'quantity' => $i->quantity, 'branch' => $i->branch?->name];

        return [
            'total_products' => $business->products()->count(), 'tracked_products' => $inventory->pluck('product_id')->unique()->count(),
            'low_stock_count' => $low->count(), 'out_of_stock_count' => $out->count(),
            'inventory_value' => $this->money($inventory->sum(fn (Inventory $i) => (float) $i->quantity * (float) $i->product->cost_price)),
            'low_stock' => $low->map($item)->values(), 'out_of_stock' => $out->map($item)->values(),
        ];
    }

    public function expenseReport(Business $business, ?int $branchId, array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $expenses = $this->expenses($business, $branchId, $from, $to);

        return [
            'total' => $this->money($expenses->sum('amount')),
            'by_category' => $expenses->groupBy(fn (Expense $e) => $e->category?->name ?? 'Tanpa Kategori')->map(fn ($rows, $name) => ['category' => $name, 'total' => $this->money($rows->sum('amount'))])->values(),
            'by_date' => $expenses->groupBy(fn (Expense $e) => $e->expense_date->toDateString())->map(fn ($rows, $date) => ['date' => $date, 'total' => $this->money($rows->sum('amount'))])->values(),
        ];
    }

    public function returnReport(Business $business, ?int $branchId, array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $returns = $this->returns($business, $branchId, $from, $to);
        $products = $returns->flatMap->items->whereNotNull('product_id')->groupBy('product_id')->map(fn ($rows) => [
            'product_id' => $rows->first()->product_id, 'name' => $rows->first()->saleItem?->name,
            'quantity' => (float) $rows->sum('quantity'),
        ])->sortByDesc('quantity')->take(20)->values();

        return [
            'return_count' => $returns->count(), 'total_refund' => $this->money($returns->sum('total_refund')),
            'top_products' => $products,
            'reasons' => $returns->filter->reason->groupBy('reason')->map(fn ($rows, $reason) => ['reason' => $reason, 'count' => $rows->count()])->values(),
        ];
    }

    private function profitFrom(Collection $sales, Collection $returns, Collection $expenses): array
    {
        $grossSales = $sales->sum(fn (Sale $sale) => $sale->items->where('item_type', '!=', 'bonus')->sum(fn ($item) => (float) $item->quantity * (float) $item->unit_price));
        $discounts = $sales->sum(fn (Sale $sale) => (float) $sale->discount_total + $sale->items->where('item_type', '!=', 'bonus')->sum('discount_amount'));
        $refunds = (float) $returns->sum('total_refund');
        $netSales = (float) $sales->sum('grand_total') - $refunds;
        $soldCost = $sales->sum(fn (Sale $sale) => $sale->items->sum(fn ($item) => (float) $item->quantity * (float) ($item->cost_price ?? 0)));
        $returnedCost = $returns->sum(fn (SaleReturn $return) => $return->items->sum(fn ($item) => (float) $item->quantity * (float) ($item->saleItem?->cost_price ?? 0)));
        $cogs = $soldCost - $returnedCost;
        $grossProfit = $netSales - $cogs;
        $expenseTotal = (float) $expenses->sum('amount');

        return [
            'gross_sales' => $this->money($grossSales), 'discounts' => $this->money($discounts),
            'returns' => $this->money($refunds), 'net_sales' => $this->money($netSales),
            'cost_of_goods' => $this->money($cogs), 'gross_profit' => $this->money($grossProfit),
            'expenses' => $this->money($expenseTotal),
            'estimated_profit_after_expenses' => $this->money($grossProfit - $expenseTotal),
        ];
    }

    private function sales(Business $business, ?int $branchId, $from, $to): Collection
    {
        return $business->sales()->where('status', 'completed')->whereBetween('completed_at', [$from, $to])
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->with(['items', 'payments'])->get();
    }

    private function returns(Business $business, ?int $branchId, $from, $to): Collection
    {
        return $business->saleReturns()->where('status', 'completed')->whereBetween('created_at', [$from, $to])
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->with('items.saleItem')->get();
    }

    private function expenses(Business $business, ?int $branchId, $from, $to): Collection
    {
        return $business->expenses()->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))->with('category:id,name')->get();
    }

    private function inventory(Business $business, ?int $branchId): Collection
    {
        return Inventory::query()->where('business_id', $business->id)
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->with(['product:id,name,cost_price,minimum_stock', 'branch:id,name'])->get();
    }

    private function payments(Collection $sales): Collection
    {
        return $sales->flatMap->payments->groupBy('method')->map(fn ($rows, $method) => [
            'method' => $method, 'total' => $this->money($rows->sum('amount')),
        ])->values();
    }

    private function money(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
