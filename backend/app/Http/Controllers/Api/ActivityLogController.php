<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'action' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $logs = $request->user()->currentBusiness()->activityLogs()
            ->with(['user:id,name,email', 'branch:id,name,code'])
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $query->where(fn (Builder $q) => $q->where('description', 'like', $search)
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $search)));
            })
            ->when($request->filled('action'), fn (Builder $q) => $q->where('action', $request->string('action')))
            ->when($request->filled('date_from'), fn (Builder $q) => $q->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn (Builder $q) => $q->whereDate('created_at', '<=', $request->date('date_to')))
            ->latest()->paginate(50)->withQueryString();

        return response()->json(['success' => true, 'message' => 'Aktivitas berhasil diambil', 'data' => $logs]);
    }
}
