<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\Navigation\ProductRegistryService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApriloEnterpriseShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_product_registry_enforces_role_isolation_and_renders_unified_aprilo_shell(): void
    {
        $org = Organization::query()->create(['name' => 'Aprilo Infotech', 'email' => 'ops@apriloinfotech.com']);

        $superRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $hrRole = Role::query()->where('slug', 'hr_admin')->firstOrFail();
        $empRole = Role::query()->where('slug', 'employee')->firstOrFail();

        $superAdmin = User::query()->create([
            'organization_id' => $org->id,
            'name' => 'Platform Root',
            'email' => 'root@aprilo.test',
            'password' => bcrypt('secret123'),
            'role' => 'super_admin',
            'role_id' => $superRole->id,
        ]);

        $hrAdmin = User::query()->create([
            'organization_id' => $org->id,
            'name' => 'Ananya HR',
            'email' => 'ananya@aprilo.test',
            'password' => bcrypt('secret123'),
            'role' => 'hr_admin',
            'role_id' => $hrRole->id,
        ]);

        $employee = User::query()->create([
            'organization_id' => $org->id,
            'name' => 'Karthik Emp',
            'email' => 'karthik@aprilo.test',
            'password' => bcrypt('secret123'),
            'role' => 'employee',
            'role_id' => $empRole->id,
        ]);

        $registry = app(ProductRegistryService::class);

        // 1. HR Admin only sees Aprilo HR (never Platform Admin or Chatbot/Commerce)
        $hrProducts = collect($registry->getAuthorizedProducts($hrAdmin))->pluck('key')->all();
        $this->assertContains('aprilo_hr', $hrProducts);
        $this->assertNotContains('platform', $hrProducts);
        $this->assertNotContains('aprilo_ai', $hrProducts);
        $this->assertNotContains('aprilo_commerce', $hrProducts);

        // 2. Super Admin sees multi-product switcher including Platform Admin & Aprilo HR
        $superProducts = collect($registry->getAuthorizedProducts($superAdmin))->pluck('key')->all();
        $this->assertContains('platform', $superProducts);
        $this->assertContains('aprilo_hr', $superProducts);
        $this->assertContains('aprilo_ai', $superProducts);

        // 3. Employee sees only Employee Portal
        $empProducts = collect($registry->getAuthorizedProducts($employee))->pluck('key')->all();
        $this->assertSame(['employee_portal'], $empProducts);

        // 4. HR Admin loads /admin/hr and receives the new Aprilo Enterprise Shell with preserved logo & floating dock
        $this->actingAs($hrAdmin)
            ->get('/admin/hr')
            ->assertOk()
            ->assertSee('ap-shell')
            ->assertSee('ap-dock')
            ->assertSee('logo.png')
            ->assertSee('Aprilo HR')
            ->assertSee('AI Copilot')
            ->assertSee('Ctrl K');

        // 5. Super Admin loads /admin/super/dashboard with Bento KPI strip, segmented tabs, and floating dock
        $this->actingAs($superAdmin)
            ->get('/admin/super/dashboard')
            ->assertOk()
            ->assertSee('ap-kpi-strip')
            ->assertSee('ap-seg-bar')
            ->assertSee('ap-dock')
            ->assertSee('Resolution Funnel');

        // 6. Organizations & Products pages render with Rich DataTable & Slide-Over Drawer
        $this->actingAs($superAdmin)
            ->get('/admin/super/organizations')
            ->assertOk()
            ->assertSee('data-aprilo-table')
            ->assertSee('addOrgDrawer')
            ->assertSee('Add Organization');

        $this->actingAs($superAdmin)
            ->get('/admin/super/products')
            ->assertOk()
            ->assertSee('data-aprilo-table')
            ->assertSee('Create New Product');
    }
}
