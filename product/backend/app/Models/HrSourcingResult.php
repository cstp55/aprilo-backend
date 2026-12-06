<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrSourcingResult extends Model
{
    use HasUuids;
    protected $fillable = [
        'organization_id',
        'requirement_id',
        'sourcing_run_id',
        'source_connection_id',
        'candidate_id',
        'external_ref',
        'dedupe_key',
        'is_duplicate',
        'duplicate_of_result_id',
        'candidate_name',
        'candidate_email',
        'candidate_phone',
        'current_title',
        'current_company',
        'location',
        'experience_years',
        'notice_period',
        'expected_ctc',
        'skills',
        'normalized_profile',
        'match_score',
        'mandatory_coverage',
        'preferred_coverage',
        'match_explanation',
        'missing_fields',
        'hr_selection_status',
        'hr_selected_by',
        'hr_selected_at',
        'hr_notes',
    ];

    protected $casts = [
        'is_duplicate' => 'boolean',
        'experience_years' => 'float',
        'expected_ctc' => 'integer',
        'skills' => 'array',
        'normalized_profile' => 'array',
        'match_score' => 'integer',
        'mandatory_coverage' => 'integer',
        'preferred_coverage' => 'integer',
        'match_explanation' => 'array',
        'missing_fields' => 'array',
        'hr_selected_at' => 'datetime',
    ];

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(HrHiringRequirement::class, 'requirement_id');
    }

    public function sourcingRun(): BelongsTo
    {
        return $this->belongsTo(HrSourcingRun::class, 'sourcing_run_id');
    }

    public function sourceConnection(): BelongsTo
    {
        return $this->belongsTo(HrSourceConnection::class, 'source_connection_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(HrCandidate::class, 'candidate_id');
    }

    public function selectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_selected_by');
    }
}
