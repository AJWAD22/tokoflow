<?php

namespace App\Services;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BranchContext
{
    public function operation(Request $request): Branch
    {
        $user = $request->user();
        $business = $user->currentBusiness();

        if (! $user->isOwner()) {
            $branch = $user->membership?->branch;
            if (! $branch || ! $branch->is_active) {
                throw ValidationException::withMessages(['branch' => ['Cabang pegawai tidak aktif.']]);
            }

            return $branch;
        }

        $requested = $request->header('X-Branch-Id');
        if ($requested === null || $requested === '' || $requested === 'all') {
            return $business->branches()->where('is_active', true)->orderBy('id')->firstOrFail();
        }

        return $business->branches()->where('is_active', true)->findOrFail((int) $requested);
    }

    public function reportBranchId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user->isOwner()) {
            return $user->membership?->branch_id;
        }

        $requested = $request->input('branch_id', $request->header('X-Branch-Id'));
        if ($requested === null || $requested === '' || $requested === 'all') {
            return null;
        }

        return $user->currentBusiness()->branches()->findOrFail((int) $requested)->id;
    }
}
