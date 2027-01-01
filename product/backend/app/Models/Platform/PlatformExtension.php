<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Product;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformExtension extends Model
{
    use HasUuids;

    protected $fillable = [
        'extension_code',
        'product_id',
        'name',
        'vendor',
        'extension_type',
        'runtime_mode',
        'required_entitlement',
        'monthly_price',
        'currency',
        'status',
        'is_public_marketplace',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'is_public_marketplace' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PlatformExtensionVersion::class, 'extension_id');
    }

    public function installations(): HasMany
    {
        return $this->hasMany(PlatformExtensionInstallation::class, 'extension_id');
    }
}
