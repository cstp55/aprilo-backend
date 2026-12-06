<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrOffer extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'application_id',
        'template_id',
        'offer_number',
        'designation',
        'compensation_json',
        'currency',
        'joining_date',
        'reporting_manager_id',
        'employment_type',
        'expires_at',
        'revision_number',
        'status',
        'acceptance_token',
        'approved_by',
        'approved_at',
        'sent_at',
        'responded_at',
        'candidate_response_notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'compensation_json' => 'array',
            'joining_date' => 'date',
            'expires_at' => 'datetime',
            'revision_number' => 'integer',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(HrApplication::class, 'application_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(HrOfferApproval::class, 'offer_id')->latest('decided_at');
    }
}
