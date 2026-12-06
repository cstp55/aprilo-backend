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
}
