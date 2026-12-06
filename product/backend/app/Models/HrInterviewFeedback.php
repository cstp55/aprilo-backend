<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrInterviewFeedback extends Model
{
    use HasUuids;

    protected $table = 'hr_interview_feedback';

    protected $fillable = [
        'interview_id',
        'interviewer_user_id',
        'overall_rating',
        'scorecard_json',
        'recommendation',
        'strengths',
        'concerns',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'overall_rating' => 'integer',
            'scorecard_json' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(HrInterview::class, 'interview_id');
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_user_id');
    }
}
