<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BranchContext;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly BranchContext $branches) {}

    public function dashboard(Request $request): JsonResponse
    {
        $filters = $this->filters($request);

        return $this->success('Dashboard berhasil diambil', $this->reports->dashboard(
            $request->user()->currentBusiness(), $this->branches->reportBranchId($request), $filters,
            $request->user()->hasPermission('reports.profit'),
        ));
    }

    public function sales(Request $request): JsonResponse
    {
        $data = $this->reportData($request, 'salesReport');
        if (! $request->user()->hasPermission('reports.profit')) {
            unset($data['total_bonus_cost']);
        }

        return $this->success('Laporan berhasil diambil', $data);
    }

    public function products(Request $request): JsonResponse
    {
        return $this->run($request, 'productReport');
    }

    public function expenses(Request $request): JsonResponse
    {
        return $this->run($request, 'expenseReport');
    }

    public function returns(Request $request): JsonResponse
    {
        return $this->run($request, 'returnReport');
    }

    public function profit(Request $request): JsonResponse
    {
        return $this->run($request, 'profitReport');
    }

    public function inventory(Request $request): JsonResponse
    {
        $this->filters($request);
        $data = $this->reports->inventoryReport(
            $request->user()->currentBusiness(), $this->branches->reportBranchId($request),
        );
        if (! $request->user()->hasPermission('reports.profit')) {
            unset($data['inventory_value']);
        }

        return $this->success('Laporan inventory berhasil diambil', $data);
    }

    public function payments(Request $request): JsonResponse
    {
        $data = $this->reports->salesReport(
            $request->user()->currentBusiness(), $this->branches->reportBranchId($request), $this->filters($request),
        );

        return $this->success('Ringkasan pembayaran berhasil diambil', ['payment_methods' => $data['payment_methods']]);
    }

    private function run(Request $request, string $method): JsonResponse
    {
        return $this->success('Laporan berhasil diambil', $this->reportData($request, $method));
    }

    private function reportData(Request $request, string $method): array
    {
        return $this->reports->{$method}(
            $request->user()->currentBusiness(), $this->branches->reportBranchId($request), $this->filters($request),
        );
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'period' => ['nullable', Rule::in(['today', 'week', 'month'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'branch_id' => ['nullable'],
        ]);
    }

    private function success(string $message, array $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data]);
    }
}
