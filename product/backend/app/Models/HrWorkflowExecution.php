<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrWorkflowExecution extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'workflow_definition_id',
        'trigger_event',
        'idempotency_key',
        'subject_type',
        'subject_id',
        'status',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(HrWorkflowDefinition::class, 'workflow_definition_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(HrWorkflowExecutionStep::class, 'execution_id')->orderBy('step_index');
    }
}
