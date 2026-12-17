<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrWorkflowDefinition extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'name',
        'category',
        'description',
        'trigger_event',
        'conditions_json',
        'actions_json',
        'steps_json',
        'attached_plugins_json',
        'last_synced_at',
        'cache_hit_count',
        'is_active',
        'version',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'conditions_json' => 'array',
            'actions_json' => 'array',
            'steps_json' => 'array',
            'attached_plugins_json' => 'array',
            'last_synced_at' => 'datetime',
            'cache_hit_count' => 'integer',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function executions(): HasMany
    {
        return $this->hasMany(HrWorkflowExecution::class, 'workflow_definition_id');
    }

    public function candidateStates(): HasMany
    {
        return $this->hasMany(HrWorkflowCandidateState::class, 'workflow_definition_id');
    }
}
