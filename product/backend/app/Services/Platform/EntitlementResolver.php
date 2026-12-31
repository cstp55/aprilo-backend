<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Platform\PlatformFeature;
use App\Models\Platform\PlatformFeatureOverride;
use App\Models\Platform\PlatformPlanFeature;
use App\Models\Platform\PlatformTenantProfile;
use App\Models\Product;

/**
 * Builds the entitlement document for a tenant+product:
 * plan feature matrix  ->  active per-tenant overrides  ->  limits.
 * Pure read; never mutates.
 */
class EntitlementResolver
{
    /**
     * @return array{features: array<string, mixed>, limits: array<string, int|null>}
     */
    public function resolve(Organization $org, Product $product, ?Plan $plan): array
    {
        $features = [];

        PlatformFeature::query()
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->get()
            ->each(function (PlatformFeature $f) use (&$features) {
                $features[$f->feature_code] = $f->default_value_json;
            });

        if ($plan) {
            PlatformPlanFeature::query()
                ->where('plan_id', $plan->id)
                ->with('feature')
                ->get()
                ->each(function (PlatformPlanFeature $pf) use (&$features) {
                    if ($pf->feature && $pf->feature->is_active) {
                        $features[$pf->feature->feature_code] = $pf->value_json;
                    }
                });
        }

        PlatformFeatureOverride::query()
            ->where('organization_id', $org->id)
            ->where('product_id', $product->id)
            ->whereNull('revoked_at')
            ->whereNull('outlet_code')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->get()
            ->each(function (PlatformFeatureOverride $o) use (&$features) {
                $features[$o->feature_code] = $o->override_value_json;
            });

        ksort($features);

        $limits = [
            'outlets' => $this->intOrNull($features['dineflow.limit.outlets'] ?? null),
            'users' => $this->intOrNull($features['dineflow.limit.users'] ?? null),
        ];

        return ['features' => $features, 'limits' => $limits];
    }

    private function intOrNull(mixed $v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }

    public function tenantProfile(Organization $org): ?PlatformTenantProfile
    {
        return PlatformTenantProfile::query()->where('organization_id', $org->id)->first();
    }
}
