<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrAiUsageLog extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'user_id',
        'feature',
        'model_name',
        'prompt_version',
        'status',
        'tokens_estimated',
        'latency_ms',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'tokens_estimated' => 'integer',
            'latency_ms' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
