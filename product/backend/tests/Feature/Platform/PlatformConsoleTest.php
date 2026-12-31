<?php

namespace Tests\Feature\Platform;

use App\Models\Organization;
use App\Models\Platform\PlatformLicence;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ApriloDineFlowProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $slug): User
    {
        $role = Role::where('slug', $slug)->first() ?? Role::forceCreate(['slug' => $slug, 'name' => ucfirst($slug)]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_only_super_admin_can_open_console(): void
    {
        $this->actingAs($this->user('org_admin'))->get('/admin/super/platform')->assertForbidden();
        $this->actingAs($this->user('super_admin'))->get('/admin/super/platform')->assertOk()->assertSee('Control Panel');
    }

    public function test_super_admin_registers_tenant_issues_and_revokes_licence(): void
    {
        $this->seed(ApriloDineFlowProductSeeder::class);
        $org = Organization::forceCreate(['name' => 'Beta Cafe']);
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->post('/admin/super/platform/tenants', [
            'organization_id' => $org->id, 'business_name' => 'Beta Cafe',
        ])->assertSessionHas('status');

        $this->actingAs($admin)->post('/admin/super/platform/licences', [
            'organization_id' => $org->id, 'plan_slug' => 'dineflow-starter',
        ])->assertSessionHas('status');

        $licence = PlatformLicence::firstOrFail();
        $this->assertSame('active', $licence->status);

        $this->actingAs($admin)->get('/admin/super/platform')->assertOk()->assertSee('TEN-10001')->assertSee($licence->licence_key);

        $this->actingAs($admin)->post("/admin/super/platform/licences/{$licence->id}/revoke", ['reason' => 'test'])
            ->assertSessionHas('status');
        $this->assertSame('revoked', $licence->fresh()->status);

        $this->actingAs($this->user('org_admin'))
            ->post("/admin/super/platform/licences/{$licence->id}/revoke", ['reason' => 'x'])->assertForbidden();
    }
}
