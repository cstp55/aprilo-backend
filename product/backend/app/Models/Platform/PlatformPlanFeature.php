<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformPlanFeature extends Model
{
    use HasUuids;

    protected $fillable = [
        'plan_id',
        'feature_id',
        'value_json',
    ];

    protected function casts(): array
    {
        return [
            'value_json' => 'array',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(PlatformFeature::class, 'feature_id');
    }
}
