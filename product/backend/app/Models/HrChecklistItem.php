<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrChecklistItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'checklist_id',
        'title',
        'owner_team',
        'verification_rule',
        'is_completed',
        'status',
        'blocked_reason',
        'evidence_notes',
        'completed_by',
        'verified_by',
        'completed_at',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_completed' => 'boolean',
            'completed_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(HrChecklist::class, 'checklist_id');
    }

    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
