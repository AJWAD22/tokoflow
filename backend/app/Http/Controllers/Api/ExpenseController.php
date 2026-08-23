<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Services\ActivityLogger;
use App\Services\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly BranchContext $branchContext,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $branch = $this->branchContext->operation($request);
        $expenses = $request->user()->currentBusiness()->expenses()
            ->where('branch_id', $branch->id)
            ->with(['category:id,name', 'user:id,name'])
            ->when($request->filled('date_from'), fn (Builder $query) => $query->whereDate('expense_date', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn (Builder $query) => $query->whereDate('expense_date', '<=', $request->date('date_to')))
            ->latest('expense_date')->latest()->limit(100)->get();

        return $this->success('Daftar pengeluaran berhasil diambil', ['expenses' => $expenses]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $branch = $this->branchContext->operation($request);
        $data = $request->validate($this->rules($business->id));
        $expense = $business->expenses()->create([
            ...$data, 'branch_id' => $branch->id, 'user_id' => $request->user()->id,
        ]);
        $this->activityLogger->log(
            $request->user(), 'expense_created', $expense, 'Pengeluaran dibuat',
            ['amount' => $expense->amount], $branch->id,
        );

        return $this->success('Pengeluaran berhasil dibuat', ['expense' => $expense->load('category:id,name')], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $expense = $this->findExpense($request, $id)->load(['category:id,name', 'user:id,name']);

        return $this->success('Pengeluaran berhasil diambil', ['expense' => $expense]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $expense = $this->findExpense($request, $id);
        $expense->update($request->validate($this->rules($business->id)));
        $this->activityLogger->log(
            $request->user(), 'expense_updated', $expense, 'Pengeluaran diperbarui',
            ['amount' => $expense->amount], $expense->branch_id,
        );

        return $this->success('Pengeluaran berhasil diperbarui', ['expense' => $expense->fresh()->load('category:id,name')]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $expense = $this->findExpense($request, $id);
        $this->activityLogger->log(
            $request->user(), 'expense_deleted', $expense, 'Pengeluaran dihapus',
            ['amount' => $expense->amount], $expense->branch_id,
        );
        $expense->delete();

        return $this->success('Pengeluaran berhasil dihapus');
    }

    private function rules(int $businessId): array
    {
        return [
            'expense_category_id' => ['nullable', Rule::exists('expense_categories', 'id')->where('business_id', $businessId)],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'description' => ['required', 'string', 'max:1000'],
            'expense_date' => ['required', 'date'],
        ];
    }

    private function findExpense(Request $request, int $id): Expense
    {
        $query = $request->user()->currentBusiness()->expenses();
        if (! $request->user()->isOwner()) {
            $query->where('branch_id', $request->user()->membership->branch_id);
        }

        return $query->findOrFail($id);
    }

    private function success(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }
}
