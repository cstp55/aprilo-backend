<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HrApplication extends Model
{
    use HasUuids;

    public const PIPELINE_STAGES = [
        'applied' => 'Applied',
        'resume_processing' => 'Resume Processing',
        'screening' => 'Screening',
        'shortlisted' => 'Shortlisted',
        'interview_scheduled' => 'Interview Scheduled',
        'technical_interview' => 'Technical Interview',
        'hr_interview' => 'HR Interview',
        'final_evaluation' => 'Final Evaluation',
        'offer_drafted' => 'Offer Drafted',
        'offer_sent' => 'Offer Sent',
        'offer_accepted' => 'Offer Accepted',
        'hired' => 'Hired',
        'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn',
    ];

    protected $fillable = [
        'organization_id',
        'consultancy_id',
        'job_posting_id',
        'candidate_id',
        'assigned_recruiter_id',
        'stage',
        'source',
        'answers_json',
        'rejection_reason',
        'submitted_to_client',
        'submitted_to_client_at',
        'tracking_token',
    ];

    protected function casts(): array
    {
        return [
            'answers_json' => 'array',
            'submitted_to_client' => 'boolean',
            'submitted_to_client_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function consultancy(): BelongsTo
    {
        return $this->belongsTo(HrConsultancy::class, 'consultancy_id');
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(HrJobPosting::class, 'job_posting_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(HrCandidate::class, 'candidate_id');
    }

    public function assignedRecruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_recruiter_id');
    }

    public function stageHistory(): HasMany
    {
        return $this->hasMany(HrApplicationStageHistory::class, 'application_id')->orderBy('changed_at');
    }

    public function screenings(): HasMany
    {
        return $this->hasMany(HrCandidateScreening::class, 'application_id')->latest();
    }

    public function latestScreening(): HasOne
    {
        return $this->hasOne(HrCandidateScreening::class, 'application_id')->latestOfMany();
    }
}
