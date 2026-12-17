<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrWorkflowPlugin extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'plugin_key',
        'display_name',
        'category',
        'provider_type',
        'description',
        'endpoint_url',
        'config_schema',
        'is_active',
        'is_system',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'config_schema' => 'array',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
