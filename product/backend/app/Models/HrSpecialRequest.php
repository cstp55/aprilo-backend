<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrSpecialRequest extends Model
{
    use HasUuids;

    public const CATEGORIES = [
        'noc_letter' => 'NOC / Address Proof Letter',
        'salary_certificate' => 'Salary / Employment Certificate',
        'asset_request' => 'IT Asset / Laptop Request',
        'reimbursement' => 'Expense Reimbursement',
        'shift_change' => 'Shift / Roster Change',
        'grievance_posh' => 'Confidential Grievance / POSH',
        'other' => 'Other HR Request',
    ];

    public const STATUSES = [
        'open' => 'Open',
        'in_review' => 'In Review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'completed' => 'Completed',
    ];

    protected $fillable = [
        'organization_id',
        'user_id',
        'request_number',
        'category',
        'subject',
        'description',
        'priority',
        'is_confidential',
        'status',
        'assigned_to',
        'resolution_notes',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'is_confidential' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', (string) $this->category));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
