<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrInterviewer extends Model
{
    use HasUuids;

    protected $fillable = [
        'interview_id',
        'user_id',
        'role',
    ];

    public function interview(): BelongsTo
    {
        return $this->belongsTo(HrInterview::class, 'interview_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
