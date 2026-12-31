<?php

namespace Tests\Feature\Platform;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\Platform\Ed25519LicenceSigner;
use Database\Seeders\ApriloDineFlowProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformApiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $roleModel = Role::where('slug', $role)->first()
            ?? Role::forceCreate(['slug' => $role, 'name' => ucfirst($role)]);

        return User::factory()->create(['role_id' => $roleModel->id]);
    }

    public function test_keys_endpoint_is_public_and_has_no_private_material(): void
    {
        $res = $this->getJson('/api/v1/platform/keys')->assertOk();
        $this->assertNotEmpty($res->json('data.keys'));
        $this->assertStringNotContainsString('private', strtolower($res->getContent()));
    }

    public function test_non_super_admin_is_forbidden_and_anonymous_is_unauthenticated(): void
    {
        $this->getJson('/api/v1/platform/tenants')->assertUnauthorized();

        Sanctum::actingAs($this->user('org_admin'));
        $this->getJson('/api/v1/platform/tenants')->assertForbidden();
        $this->postJson('/api/v1/platform/licences', [])->assertForbidden();
    }

    public function test_super_admin_issues_licence_and_service_token_pulls_only_with_valid_token(): void
    {
        $this->seed(ApriloDineFlowProductSeeder::class);
        config(['platform_control.service_tokens.dineflow_pull_token' => 'svc-secret']);

        $org = Organization::forceCreate(['name' => 'ABC Foods']);
        Sanctum::actingAs($this->user('super_admin'));

        $tenant = $this->postJson('/api/v1/platform/tenants', [
            'organization_id' => $org->id, 'business_name' => 'ABC Foods',
        ])->assertCreated()->json('data.tenant_code');
        $this->assertSame('TEN-10001', $tenant);

        $this->postJson('/api/v1/platform/licences', [
            'organization_id' => $org->id, 'plan_slug' => 'dineflow-growth',
        ])->assertCreated()->assertJsonPath('data.status', 'active');

        $this->app['auth']->forgetGuards();

        $this->getJson("/api/v1/platform/snapshots/{$tenant}")->assertUnauthorized();
        $this->withToken('wrong')->getJson("/api/v1/platform/snapshots/{$tenant}")->assertUnauthorized();

        $env = $this->withToken('svc-secret')->getJson("/api/v1/platform/snapshots/{$tenant}")
            ->assertOk()->json('data');
        $payload = app(Ed25519LicenceSigner::class)
            ->verifyEnvelope($env['kid'], $env['payload'], $env['signature']);
        $this->assertSame($tenant, $payload['tenant_id']);
        $this->assertTrue($payload['features']['dineflow.online_ordering']);

        // Unknown tenant never leaks another tenant's licence.
        $this->withToken('svc-secret')->getJson('/api/v1/platform/snapshots/TEN-99999')->assertNotFound();
    }
}
