<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrWorkflowCandidateState extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'workflow_definition_id',
        'execution_id',
        'candidate_id',
        'candidate_name',
        'candidate_email',
        'candidate_phone',
        'current_role_title',
        'experience_years',
        'location',
        'skills_json',
        'source_plugin_key',
        'match_score',
        'current_node_key',
        'node_status',
        'last_contacted_at',
        'follow_up_count',
        'notes',
        'interview_meta_json',
        'history_json',
    ];

    protected function casts(): array
    {
        return [
            'skills_json' => 'array',
            'interview_meta_json' => 'array',
            'history_json' => 'array',
            'experience_years' => 'float',
            'match_score' => 'integer',
            'follow_up_count' => 'integer',
            'last_contacted_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function workflowDefinition(): BelongsTo
    {
        return $this->belongsTo(HrWorkflowDefinition::class, 'workflow_definition_id');
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(HrWorkflowExecution::class, 'execution_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(HrCandidate::class, 'candidate_id');
    }
}
