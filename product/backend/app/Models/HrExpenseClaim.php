<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrExpenseClaim extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'user_id',
        'claim_number',
        'title',
        'category',
        'expense_date',
        'amount',
        'currency',
        'receipt_reference',
        'description',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'reimbursed_at',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'integer',
            'reviewed_at' => 'datetime',
            'reimbursed_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
