<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Product;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformFeature extends Model
{
    use HasUuids;

    protected $fillable = [
        'product_id',
        'feature_code',
        'module_code',
        'name',
        'feature_type',
        'default_value_json',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_value_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function planFeatures(): HasMany
    {
        return $this->hasMany(PlatformPlanFeature::class, 'feature_id');
    }
}
