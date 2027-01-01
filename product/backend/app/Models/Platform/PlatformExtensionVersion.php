<?php

declare(strict_types=1);

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformExtensionVersion extends Model
{
    use HasUuids;

    protected $fillable = [
        'extension_id',
        'version',
        'core_min_version',
        'core_max_version',
        'package_uri',
        'checksum_sha256',
        'manifest_json',
        'permissions_json',
        'dependencies_json',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'manifest_json' => 'array',
            'permissions_json' => 'array',
            'dependencies_json' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function extension(): BelongsTo
    {
        return $this->belongsTo(PlatformExtension::class, 'extension_id');
    }

    /**
     * Validate SemVer core compatibility (e.g. core 1.2.0 against min 1.0.0 and max 1.x or 2.0.0).
     */
    public function isCompatibleWithCore(string $coreVersion): bool
    {
        if (version_compare($coreVersion, $this->core_min_version, '<')) {
            return false;
        }

        if ($this->core_max_version === null || $this->core_max_version === '') {
            return true;
        }

        $max = trim($this->core_max_version);
        if (str_ends_with($max, '.x') || str_ends_with($max, '.*')) {
            $major = explode('.', $max)[0];
            $nextMajor = ((int) $major + 1).'.0.0';

            return version_compare($coreVersion, $nextMajor, '<');
        }

        return version_compare($coreVersion, $max, '<=');
    }
}
