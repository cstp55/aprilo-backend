<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrSourcingRun extends Model
{
    use HasUuids;
    protected $fillable = [
        'organization_id',
        'requirement_id',
        'triggered_by',
        'status',
        'selected_source_ids',
        'source_summary',
        'total_fetched',
        'total_normalized',
        'duplicates_merged',
        'high_match_count',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'selected_source_ids' => 'array',
        'source_summary' => 'array',
        'total_fetched' => 'integer',
        'total_normalized' => 'integer',
        'duplicates_merged' => 'integer',
        'high_match_count' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(HrHiringRequirement::class, 'requirement_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(HrSourcingResult::class, 'sourcing_run_id')->orderByDesc('match_score');
    }
}
