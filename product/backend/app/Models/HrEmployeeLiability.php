<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrEmployeeLiability extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'user_id',
        'asset_id',
        'liability_type',
        'reference_code',
        'original_amount',
        'recovered_amount',
        'outstanding_amount',
        'currency',
        'due_date',
        'status',
        'notes',
        'approved_by',
    ];

    protected $casts = [
        'original_amount' => 'integer',
        'recovered_amount' => 'integer',
        'outstanding_amount' => 'integer',
        'due_date' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(HrAsset::class, 'asset_id');
    }
}
