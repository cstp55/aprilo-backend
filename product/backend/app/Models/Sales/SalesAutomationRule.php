<?php

namespace App\Models\Sales;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesAutomationRule extends Model
{
    use HasUuids;

    protected $table = 'sales_automation_rules';

    protected $fillable = [
        'organization_id',
        'name',
        'trigger_event',
        'conditions',
        'actions',
        'is_active',
        'executions_count',
        'last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'actions' => 'array',
            'is_active' => 'boolean',
            'executions_count' => 'integer',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
