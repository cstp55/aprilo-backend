<?php

namespace Tests\Feature\Platform;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Platform\PlatformFeatureOverride;
use App\Models\Platform\PlatformLicence;
use App\Models\Product;
use App\Services\Platform\Ed25519LicenceSigner;
use App\Services\Platform\LicenceIssuer;
use App\Services\Platform\TenantCodeService;
use Database\Seeders\ApriloDineFlowProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LicenceIssuanceTest extends TestCase
{
    use RefreshDatabase;

    private function org(string $name): Organization
    {
        return Organization::forceCreate(['name' => $name]);
    }

    public function test_signature_verifies_and_tamper_is_rejected(): void
    {
        $signer = app(Ed25519LicenceSigner::class);
        $env = $signer->signSnapshot(['b' => 2, 'a' => 1]);

        $payload = $signer->verifyEnvelope($env['kid'], $env['payload_b64'], $env['signature_b64']);
        $this->assertSame(1, $payload['a']);

        $tampered = Ed25519LicenceSigner::base64UrlEncode('{"a":1,"b":3}');
        $this->expectException(\Throwable::class);
        $signer->verifyEnvelope($env['kid'], $tampered, $env['signature_b64']);
    }

    public function test_tenant_codes_are_sequential_and_stable(): void
    {
        $svc = app(TenantCodeService::class);
        $a = $svc->ensureProfile($this->org('A'));
        $b = $svc->ensureProfile($this->org('B'));

        $this->assertSame('TEN-10001', $a->tenant_code);
        $this->assertSame('TEN-10002', $b->tenant_code);
        $this->assertSame($a->id, $svc->ensureProfile($a->organization)->id);
    }

    public function test_growth_licence_features_overrides_and_versioning(): void
    {
        $this->seed(ApriloDineFlowProductSeeder::class);
        $this->seed(ApriloDineFlowProductSeeder::class); // idempotent

        $product = Product::where('slug', 'aprilo-dineflow')->firstOrFail();
        $growth = Plan::where('slug', 'dineflow-growth')->firstOrFail();
        $starter = Plan::where('slug', 'dineflow-starter')->firstOrFail();
        $this->assertSame(4, Plan::where('product_id', $product->id)->count());

        $orgA = $this->org('ABC Foods');
        $orgB = $this->org('Beta Cafe');
        $issuer = app(LicenceIssuer::class);

        $la = $issuer->issue($orgA, $product, $growth);
        $lb = $issuer->issue($orgB, $product, $starter);

        $fa = $la->snapshot_payload_json['features'];
        $fb = $lb->snapshot_payload_json['features'];
        $this->assertTrue($fa['dineflow.online_ordering']);
        $this->assertFalse($fb['dineflow.online_ordering']);
        $this->assertFalse($fa['dineflow.aggregator_integration']);
        $this->assertSame(2, $la->snapshot_payload_json['limits']['outlets']);
        $this->assertSame(1, $lb->snapshot_payload_json['limits']['outlets']);
        $this->assertNotSame($la->snapshot_payload_json['tenant_id'], $lb->snapshot_payload_json['tenant_id']);

        // Override for A only, then re-issue -> version 2, previous superseded, B untouched.
        PlatformFeatureOverride::create([
            'organization_id' => $orgA->id,
            'product_id' => $product->id,
            'feature_code' => 'dineflow.aggregator_integration',
            'override_value_json' => true,
            'reason' => 'approved pilot',
        ]);
        $la2 = $issuer->issue($orgA, $product, $growth);
        $this->assertSame(2, $la2->licence_version);
        $this->assertTrue($la2->snapshot_payload_json['features']['dineflow.aggregator_integration']);
        $this->assertSame(PlatformLicence::STATUS_EXPIRED, $la->fresh()->status);
        $this->assertFalse($lb->fresh()->snapshot_payload_json['features']['dineflow.aggregator_integration']);

        $issuer->revoke($la2, 'non-payment');
        $this->assertSame(PlatformLicence::STATUS_REVOKED, $la2->fresh()->status);
        $this->assertSame(3, $la2->events()->count() + 1); // issued + revoked (+1 for v1 stand-in)
    }
}
