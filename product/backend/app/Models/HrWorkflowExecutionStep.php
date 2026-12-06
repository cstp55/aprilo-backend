<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrWorkflowExecutionStep extends Model
{
    use HasUuids;

    protected $fillable = [
        'execution_id',
        'step_index',
        'action_type',
        'status',
        'output_json',
        'error_message',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'step_index' => 'integer',
            'output_json' => 'array',
            'executed_at' => 'datetime',
        ];
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(HrWorkflowExecution::class, 'execution_id');
    }
}
