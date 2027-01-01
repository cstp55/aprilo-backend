<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\Organization;
use App\Models\Platform\PlatformTenantProfile;
use Illuminate\Support\Facades\DB;

class TenantCodeService
{
    /** Create (or return existing) tenant profile with sequential TEN-xxxxx code. */
    public function ensureProfile(Organization $org, array $attrs = []): PlatformTenantProfile
    {
        $existing = PlatformTenantProfile::query()->where('organization_id', $org->id)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($org, $attrs) {
            return PlatformTenantProfile::create([
                'organization_id' => $org->id,
                'tenant_code' => $this->nextCode(),
                'business_name' => $attrs['business_name'] ?? ($org->name ?? 'Unnamed'),
                'primary_contact_email' => $attrs['primary_contact_email'] ?? null,
                'primary_contact_phone' => $attrs['primary_contact_phone'] ?? null,
                'deployment_tier' => $attrs['deployment_tier'] ?? 'shared',
                'status' => 'active',
            ]);
        });
    }

    public function nextCode(): string
    {
        $prefix = (string) config('platform_control.defaults.tenant_code_prefix', 'TEN-');

        $max = PlatformTenantProfile::query()
            ->lockForUpdate()
            ->where('tenant_code', 'like', $prefix.'%')
            ->pluck('tenant_code')
            ->map(fn ($c) => (int) substr((string) $c, strlen($prefix)))
            ->max() ?? 10000;

        return $prefix.($max + 1);
    }
}
