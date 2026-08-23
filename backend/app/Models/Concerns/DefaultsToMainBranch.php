<?php

namespace App\Models\Concerns;

use App\Models\Branch;

trait DefaultsToMainBranch
{
    protected static function bootDefaultsToMainBranch(): void
    {
        static::creating(function ($model): void {
            if (! $model->branch_id && $model->business_id) {
                $model->branch_id = Branch::query()
                    ->where('business_id', $model->business_id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->value('id');
            }
        });
    }
}
