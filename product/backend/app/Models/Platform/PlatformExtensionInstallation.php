<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformExtensionInstallation extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'deployment_id',
        'extension_id',
        'extension_version_id',
        'status',
        'configuration_json',
        'activated_by_user_id',
        'activated_at',
        'deactivated_at',
    ];

    protected function casts(): array
    {
        return [
            'configuration_json' => 'array',
            'activated_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function deployment(): BelongsTo
    {
        return $this->belongsTo(PlatformDeployment::class, 'deployment_id');
    }

    public function extension(): BelongsTo
    {
        return $this->belongsTo(PlatformExtension::class, 'extension_id');
    }

    public function extensionVersion(): BelongsTo
    {
        return $this->belongsTo(PlatformExtensionVersion::class, 'extension_version_id');
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by_user_id');
    }
}
