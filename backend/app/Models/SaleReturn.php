<?php

namespace App\Models;

use App\Models\Concerns\DefaultsToMainBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleReturn extends Model
{
    use DefaultsToMainBranch;

    protected $table = 'returns';

    protected $fillable = [
        'business_id', 'branch_id', 'sale_id', 'user_id', 'return_number', 'total_refund',
        'refund_method', 'reason', 'status',
    ];

    protected function casts(): array
    {
        return ['total_refund' => 'decimal:2'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }
}
