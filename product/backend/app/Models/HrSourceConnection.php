<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrSourceConnection extends Model
{
    use HasUuids;
    public const STATUS_ACTIVE = 'active';
    public const STATUS_NOT_CONFIGURED = 'not_configured';
    public const STATUS_ERROR = 'error';
    public const STATUS_DISABLED = 'disabled';

    protected $fillable = [
        'organization_id',
        'provider_key',
        'display_name',
        'provider_type',
        'status',
        'is_demo',
        'capabilities',
        'config',
        'last_tested_at',
        'last_error',
        'created_by',
    ];

    protected $casts = [
        'is_demo' => 'boolean',
        'capabilities' => 'array',
        'config' => 'array',
        'last_tested_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
