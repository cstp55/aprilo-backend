<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrCandidateScreening extends Model
{
    use HasUuids;

    public const DEFAULT_WEIGHTS = [
        'required_skills' => 35,
        'relevant_experience' => 25,
        'domain_knowledge' => 20,
        'education_certifications' => 10,
        'other_criteria' => 10,
    ];

    protected $fillable = [
        'organization_id',
        'application_id',
        'match_score',
        'weights_used',
        'criteria_breakdown',
        'matched_skills',
        'missing_skills',
        'screening_questions',
        'explanation',
        'scoring_version',
        'model_name',
        'recruiter_override_decision',
        'recruiter_override_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'match_score' => 'integer',
            'weights_used' => 'array',
            'criteria_breakdown' => 'array',
            'matched_skills' => 'array',
            'missing_skills' => 'array',
            'screening_questions' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(HrApplication::class, 'application_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
