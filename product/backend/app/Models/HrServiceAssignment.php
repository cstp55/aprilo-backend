<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrServiceAssignment extends Model
{
    use HasUuids;

    protected $fillable = [
        'consultancy_client_id',
        'recruiter_user_id',
        'job_posting_id',
        'assignment_role',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function consultancyClient(): BelongsTo
    {
        return $this->belongsTo(HrConsultancyClient::class, 'consultancy_client_id');
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recruiter_user_id');
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(HrJobPosting::class, 'job_posting_id');
    }
}
