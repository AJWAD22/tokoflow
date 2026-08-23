<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    public function log(User $user, string $action, ?Model $subject, string $description, array $metadata = [], ?int $branchId = null): ActivityLog
    {
        unset($metadata['password'], $metadata['token'], $metadata['password_confirmation']);

        return ActivityLog::create([
            'business_id' => $user->currentBusiness()->id,
            'branch_id' => $branchId,
            'user_id' => $user->id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'metadata' => $metadata ?: null,
        ]);
    }
}
