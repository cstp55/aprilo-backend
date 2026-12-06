<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrAgentExecution extends Model
{
    use HasUuids;
    protected $fillable = [
        'organization_id',
        'requirement_id',
        'sourcing_run_id',
        'agent_key',
        'agent_name',
        'action',
        'model_provider',
        'execution_mode',
        'status',
        'input_summary',
        'output_summary',
        'metadata',
        'confidence_score',
        'duration_ms',
        'error_message',
        'actor_user_id',
    ];

    protected $casts = [
        'metadata' => 'array',
        'confidence_score' => 'float',
        'duration_ms' => 'integer',
    ];

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(HrHiringRequirement::class, 'requirement_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
