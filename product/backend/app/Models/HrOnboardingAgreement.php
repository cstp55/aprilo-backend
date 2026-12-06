<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrOnboardingAgreement extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'checklist_id',
        'checklist_item_id',
        'user_id',
        'agreement_title',
        'agreement_body',
        'sign_token',
        'status',
        'signed_by_name',
        'signed_email',
        'signed_ip',
        'signed_user_agent',
        'document_hash',
        'signed_at',
        'created_by',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(HrChecklist::class, 'checklist_id');
    }

    public function checklistItem(): BelongsTo
    {
        return $this->belongsTo(HrChecklistItem::class, 'checklist_item_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
