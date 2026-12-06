<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrJobPosting extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'consultancy_id',
        'department_id',
        'title',
        'slug',
        'employment_type',
        'work_mode',
        'location',
        'experience_range',
        'salary_range',
        'currency',
        'skills_required',
        'scoring_weights',
        'custom_questions',
        'description',
        'openings_count',
        'revision_number',
        'status',
        'approval_status',
        'approved_by',
        'approved_at',
        'published_at',
        'created_by',
        'hiring_manager_id',
    ];

    protected function casts(): array
    {
        return [
            'skills_required' => 'array',
            'scoring_weights' => 'array',
            'custom_questions' => 'array',
            'openings_count' => 'integer',
            'revision_number' => 'integer',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function consultancy(): BelongsTo
    {
        return $this->belongsTo(HrConsultancy::class, 'consultancy_id');
    }

    public function hiringManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hiring_manager_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(HrApplication::class, 'job_posting_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(HrCandidate::class, 'job_posting_id');
    }
}
