<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Organization;
use App\Models\Product;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformLicence extends Model
{
    use HasUuids;

    public const STATUS_TRIAL = 'trial';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_GRACE_PERIOD = 'grace_period';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'organization_id',
        'product_id',
        'subscription_id',
        'deployment_id',
        'licence_key',
        'licence_version',
        'status',
        'signing_kid',
        'snapshot_payload_json',
        'payload_b64',
        'signature_b64',
        'issued_at',
        'valid_until',
        'grace_until',
        'revoked_at',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'licence_version' => 'integer',
            'snapshot_payload_json' => 'array',
            'issued_at' => 'datetime',
            'valid_until' => 'datetime',
            'grace_until' => 'datetime',
            'revoked_at' => 'datetime',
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

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function deployment(): BelongsTo
    {
        return $this->belongsTo(PlatformDeployment::class, 'deployment_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PlatformLicenceEvent::class, 'licence_id');
    }
}
