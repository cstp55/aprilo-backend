<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrHiringRequirement extends Model
{
    use HasUuids;
    public const STATUS_DRAFT = 'draft';
    public const STATUS_CLARIFICATION = 'clarification';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_READY_TO_SOURCE = 'ready_to_source';
    public const STATUS_SOURCING = 'sourcing';
    public const STATUS_CANDIDATE_REVIEW = 'candidate_review';
    public const STATUS_ENGAGEMENT = 'engagement';
    public const STATUS_INTERVIEWING = 'interviewing';
    public const STATUS_OFFER = 'offer';
    public const STATUS_PARTIALLY_FILLED = 'partially_filled';
    public const STATUS_FILLED = 'filled';
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_CANCELLED = 'cancelled';

    public const ORDERED_STAGES = [
        self::STATUS_DRAFT,
        self::STATUS_CLARIFICATION,
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_READY_TO_SOURCE,
        self::STATUS_SOURCING,
        self::STATUS_CANDIDATE_REVIEW,
        self::STATUS_ENGAGEMENT,
        self::STATUS_INTERVIEWING,
        self::STATUS_OFFER,
        self::STATUS_PARTIALLY_FILLED,
        self::STATUS_FILLED,
    ];

    protected $fillable = [
        'organization_id',
        'department_id',
        'job_posting_id',
        'consultancy_client_id',
        'workflow_definition_id',
        'requirement_code',
        'title',
        'role_family',
        'raw_prompt',
        'summary',
        'headcount',
        'filled_count',
        'min_experience_years',
        'max_experience_years',
        'location',
        'work_mode',
        'employment_type',
        'currency',
        'salary_min',
        'salary_max',
        'notice_period_preference',
        'priority',
        'status',
        'clarifying_questions',
        'clarification_answers',
        'ai_extraction_meta',
        'workflow_steps_snapshot',
        'created_by',
        'approved_by',
        'approved_at',
        'approval_notes',
    ];

    protected $casts = [
        'headcount' => 'integer',
        'filled_count' => 'integer',
        'min_experience_years' => 'float',
        'max_experience_years' => 'float',
        'salary_min' => 'integer',
        'salary_max' => 'integer',
        'clarifying_questions' => 'array',
        'clarification_answers' => 'array',
        'ai_extraction_meta' => 'array',
        'workflow_steps_snapshot' => 'array',
        'approved_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(HrJobPosting::class, 'job_posting_id');
    }

    public function consultancyClient(): BelongsTo
    {
        return $this->belongsTo(HrConsultancyClient::class, 'consultancy_client_id');
    }

    public function workflowDefinition(): BelongsTo
    {
        return $this->belongsTo(HrWorkflowDefinition::class, 'workflow_definition_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function skills(): HasMany
    {
        return $this->hasMany(HrRequirementSkill::class, 'requirement_id');
    }

    public function sourcingRuns(): HasMany
    {
        return $this->hasMany(HrSourcingRun::class, 'requirement_id')->latest();
    }

    public function sourcingResults(): HasMany
    {
        return $this->hasMany(HrSourcingResult::class, 'requirement_id')->orderByDesc('match_score');
    }

    public function agentExecutions(): HasMany
    {
        return $this->hasMany(HrAgentExecution::class, 'requirement_id')->latest();
    }

    public function isApprovedForSourcing(): bool
    {
        return $this->approved_at !== null && in_array($this->status, [
            self::STATUS_READY_TO_SOURCE,
            self::STATUS_SOURCING,
            self::STATUS_CANDIDATE_REVIEW,
            self::STATUS_ENGAGEMENT,
            self::STATUS_INTERVIEWING,
            self::STATUS_OFFER,
            self::STATUS_PARTIALLY_FILLED,
        ], true);
    }
}
