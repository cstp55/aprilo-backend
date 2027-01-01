<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Platform\PlatformLicence;
use App\Models\Platform\PlatformLicenceEvent;
use App\Models\Product;
use App\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues versioned, Ed25519-signed entitlement licences. Historical versions
 * are never overwritten; a new issue supersedes the previous active licence.
 */
class LicenceIssuer
{
    public function __construct(
        private readonly Ed25519LicenceSigner $signer,
        private readonly EntitlementResolver $resolver,
        private readonly TenantCodeService $tenantCodes,
    ) {}

    public function issue(
        Organization $org,
        Product $product,
        ?Plan $plan = null,
        ?Subscription $subscription = null,
        ?string $deploymentId = null,
        ?string $actorUserId = null,
        ?Carbon $validUntil = null,
    ): PlatformLicence {
        return DB::transaction(function () use ($org, $product, $plan, $subscription, $deploymentId, $actorUserId, $validUntil) {
            $profile = $this->tenantCodes->ensureProfile($org);
            $plan ??= $subscription?->plan_id ? Plan::find($subscription->plan_id) : null;
            $ent = $this->resolver->resolve($org, $product, $plan);

            $version = (int) PlatformLicence::query()
                ->where('organization_id', $org->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->max('licence_version') + 1;

            $issuedAt = now();
            $validUntil ??= $subscription?->current_cycle_end
                ?? $issuedAt->copy()->addHours((int) config('platform_control.defaults.snapshot_ttl_hours', 168));
            $graceUntil = $validUntil->copy()->addHours((int) config('platform_control.defaults.grace_hours', 72));

            $payload = [
                'schema' => 1,
                'tenant_id' => $profile->tenant_code,
                'organization_id' => (string) $org->id,
                'business_name' => $profile->business_name,
                'product' => $product->slug,
                'deployment_tier' => $profile->deployment_tier,
                'subscription' => [
                    'plan' => $plan?->slug,
                    'status' => $subscription?->status ?? 'active',
                ],
                'limits' => $ent['limits'],
                'features' => $ent['features'],
                'licence_version' => $version,
                'issued_at' => $issuedAt->toIso8601String(),
                'valid_until' => $validUntil->toIso8601String(),
                'grace_until' => $graceUntil->toIso8601String(),
            ];

            $env = $this->signer->signSnapshot($payload);

            // Supersede previous active licences for this tenant/product.
            PlatformLicence::query()
                ->where('organization_id', $org->id)
                ->where('product_id', $product->id)
                ->whereIn('status', [PlatformLicence::STATUS_ACTIVE, PlatformLicence::STATUS_TRIAL, PlatformLicence::STATUS_GRACE_PERIOD])
                ->update(['status' => PlatformLicence::STATUS_EXPIRED]);

            $licence = PlatformLicence::create([
                'organization_id' => $org->id,
                'product_id' => $product->id,
                'subscription_id' => $subscription?->id,
                'deployment_id' => $deploymentId,
                'licence_key' => 'LIC-'.strtoupper(Str::random(20)),
                'licence_version' => $version,
                'status' => PlatformLicence::STATUS_ACTIVE,
                'signing_kid' => $env['kid'],
                'snapshot_payload_json' => $env['payload'],
                'payload_b64' => $env['payload_b64'],
                'signature_b64' => $env['signature_b64'],
                'issued_at' => $issuedAt,
                'valid_until' => $validUntil,
                'grace_until' => $graceUntil,
            ]);

            $this->event($licence, 'issued', $actorUserId, null, ['version' => $version]);

            return $licence;
        });
    }

    public function revoke(PlatformLicence $licence, string $reason, ?string $actorUserId = null): PlatformLicence
    {
        $licence->update([
            'status' => PlatformLicence::STATUS_REVOKED,
            'revoked_at' => now(),
            'revocation_reason' => $reason,
        ]);
        $this->event($licence, 'revoked', $actorUserId, $reason);

        return $licence;
    }

    /** Transport envelope consumed by DineFlow. */
    public function envelope(PlatformLicence $licence): array
    {
        return [
            'kid' => $licence->signing_kid,
            'payload' => $licence->payload_b64,
            'signature' => $licence->signature_b64,
            'status' => $licence->status,
            'licence_version' => $licence->licence_version,
        ];
    }

    private function event(PlatformLicence $l, string $type, ?string $actor, ?string $reason, array $meta = []): void
    {
        PlatformLicenceEvent::create([
            'licence_id' => $l->id,
            'organization_id' => $l->organization_id,
            'event_type' => $type,
            'actor_user_id' => $actor,
            'reason' => $reason,
            'metadata_json' => $meta ?: null,
        ]);
    }
}
