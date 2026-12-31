<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformTenantProfile extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'tenant_code',
        'business_name',
        'primary_contact_email',
        'primary_contact_phone',
        'primary_domain',
        'deployment_tier',
        'status',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
