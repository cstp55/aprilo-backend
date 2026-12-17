<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrCandidate extends Model
{
    use HasUuids;

    public const STAGES = [
        'applied' => 'Applied',
        'screening' => 'AI Screened',
        'interview' => 'Interview',
        'offer' => 'Offer Sent',
        'hired' => 'Hired',
        'rejected' => 'Rejected',
    ];

    protected $fillable = [
        'organization_id',
        'consultancy_id',
        'job_posting_id',
        'name',
        'email',
        'normalized_email',
        'portal_password',
        'portal_must_change_password',
        'portal_password_generated_at',
        'portal_reset_token',
        'portal_reset_expires_at',
        'portal_last_login_at',
        'phone',
        'normalized_phone',
        'location',
        'current_company',
        'experience_years',
        'notice_period_days',
        'current_ctc',
        'expected_ctc',
        'source',
        'resume_text',
        'resume_file_path',
        'skills',
        'parsed_profile',
        'stage',
        'ai_match_score',
        'ai_fit_category',
        'ai_summary',
        'interview_at',
        'interviewer_id',
        'notes',
    ];

    protected $hidden = [
        'portal_password',
        'portal_reset_token',
    ];

    protected function casts(): array
    {
        return [
            'experience_years' => 'float',
            'notice_period_days' => 'integer',
            'skills' => 'array',
            'parsed_profile' => 'array',
            'ai_match_score' => 'integer',
            'interview_at' => 'datetime',
            'portal_must_change_password' => 'boolean',
            'portal_password_generated_at' => 'datetime',
            'portal_reset_expires_at' => 'datetime',
            'portal_last_login_at' => 'datetime',
        ];
    }

    public function applications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(HrApplication::class, 'candidate_id');
    }

    public function documents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(HrCandidateDocument::class, 'candidate_id');
    }

    public function consents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(HrCandidateConsent::class, 'candidate_id');
    }

    public const FIT_CATEGORIES = [
        'best_fit' => 'Best Fit (AI >= 80%)',
        'strong_fit' => 'Strong Fit (65-79%)',
        'potential_fit' => 'Potential Fit (50-64%)',
        'low_fit' => 'Low Fit (< 50%)',
    ];

    public static function resolveFitCategory(int $score): string
    {
        if ($score >= 80) {
            return 'best_fit';
        }
        if ($score >= 65) {
            return 'strong_fit';
        }
        if ($score >= 50) {
            return 'potential_fit';
        }

        return 'low_fit';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(HrJobPosting::class, 'job_posting_id');
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}
