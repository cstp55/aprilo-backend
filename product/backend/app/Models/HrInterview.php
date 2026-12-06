<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrInterview extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'application_id',
        'round_name',
        'round_number',
        'mode',
        'meeting_link',
        'location',
        'scheduled_at',
        'duration_minutes',
        'timezone',
        'status',
        'outcome',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'duration_minutes' => 'integer',
            'scheduled_at' => 'datetime',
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

    public function interviewers(): HasMany
    {
        return $this->hasMany(HrInterviewer::class, 'interview_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(HrInterviewFeedback::class, 'interview_id');
    }
}
