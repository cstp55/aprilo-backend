<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Organization;
use App\Models\Product;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformDeployment extends Model
{
    use HasUuids;

    protected $fillable = [
        'deployment_code',
        'organization_id',
        'product_id',
        'deployment_type',
        'environment',
        'region',
        'primary_domain',
        'core_version',
        'database_mode',
        'status',
        'last_heartbeat_at',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'last_heartbeat_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function licences(): HasMany
    {
        return $this->hasMany(PlatformLicence::class, 'deployment_id');
    }

    public function extensionInstallations(): HasMany
    {
        return $this->hasMany(PlatformExtensionInstallation::class, 'deployment_id');
    }
}
