<?php

namespace Tests\Feature;

use App\Models\HrOrganizationSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrWorkplaceOperationsAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $hrAdmin;
    private User $superAdmin;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $hrRole = Role::query()->where('slug', 'hr_admin')->firstOrFail();
        $empRole = Role::query()->where('slug', 'employee')->firstOrFail();
        $superRole = Role::query()->where('slug', 'super_admin')->firstOrFail();

        $this->org = Organization::query()->create([
            'name' => 'Aprilo Workplace Test Org',
            'email' => 'ops@workplace-test.example',
            'status' => 'active',
            'plan' => 'enterprise',
        ]);

        $this->hrAdmin = User::query()->create([
            'organization_id' => $this->org->id,
            'name' => 'HR Operations Lead',
            'email' => 'hr.ops@workplace-test.example',
            'password' => bcrypt('Secret#2026'),
            'role' => 'hr_admin',
            'role_id' => $hrRole->id,
            'status' => 'active',
        ]);

        $this->employee = User::query()->create([
            'organization_id' => $this->org->id,
            'name' => 'Rohan Java Dev',
            'email' => 'rohan@workplace-test.example',
            'password' => bcrypt('Secret#2026'),
            'role' => 'employee',
            'role_id' => $empRole->id,
            'status' => 'active',
        ]);

        $this->superAdmin = User::query()->create([
            'organization_id' => $this->org->id,
            'name' => 'Aprilo Super Admin',
            'email' => 'super@aprilo-test.example',
            'password' => bcrypt('Secret#2026'),
            'role' => 'super_admin',
            'role_id' => $superRole->id,
            'status' => 'active',
        ]);
    }

    public function test_hr_settings_branding_custom_role_and_demo_expiry_super_admin_flow(): void
    {
        Sanctum::actingAs($this->hrAdmin);

        // 1. Update branding (colors, tagline, signatory)
        $this->postJson('/api/v1/hr/settings/branding', [
            'company_display_name' => 'NovaTech Engineering Pvt Ltd',
            'company_tagline' => 'Building Enterprise AI',
            'primary_color' => '#059669',
            'secondary_color' => '#1e293b',
            'signatory_name' => 'Meera Nair',
            'signatory_title' => 'VP People',
        ])->assertOk()
            ->assertJsonPath('data.company_display_name', 'NovaTech Engineering Pvt Ltd')
            ->assertJsonPath('data.primary_color', '#059669');

        // 2. HR creates a custom desk role (IT Asset Manager)
        $this->postJson('/api/v1/hr/settings/roles', [
            'name' => 'IT Asset Manager',
            'description' => 'Handles laptops and asset allocations',
            'permission_slugs' => ['hr.dashboard.view', 'employee.validate'],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'IT Asset Manager');

        // 3. Simulate Demo Expiry -> Tenant submits activation request -> Super Admin leaves message & reactivates
        HrOrganizationSetting::query()
            ->where('organization_id', $this->org->id)
            ->update([
                'subscription_status' => 'demo_active',
                'demo_expires_at' => now()->subDay(),
            ]);

        $this->getJson('/api/v1/hr/settings')
            ->assertOk()
            ->assertJsonPath('data.is_demo_expired', true);

        $this->postJson('/api/v1/hr/settings/activation-request', [
            'note' => 'Please activate our 50-seat Enterprise HR & Asset Operations plan.',
        ])->assertOk()
            ->assertJsonPath('data.activation_request_status', 'pending');

        // Super Admin responds with a message visible in the overlay & extends/activates
        Sanctum::actingAs($this->superAdmin);
        $this->postJson("/api/v1/hr/admin/activation-requests/{$this->org->id}/respond", [
            'super_admin_response_message' => 'Invoice sent — your workspace is now active for 30 more days.',
            'activation_request_status' => 'approved',
            'extend_demo_days' => 30,
        ])->assertOk()
            ->assertJsonPath('data.is_demo_expired', false)
            ->assertJsonPath('data.super_admin_response_message', 'Invoice sent — your workspace is now active for 30 more days.');
    }

    public function test_asset_lifecycle_procurement_auto_registration_and_resource_intelligence(): void
    {
        Sanctum::actingAs($this->hrAdmin);

        // 1. Register Vendor & Purchase Order with automatic inventory stock check
        $vendorId = $this->postJson('/api/v1/hr/procurement/vendors', [
            'name' => 'Deccan IT Systems',
            'category' => 'it_hardware',
            'contact_email' => 'sales@deccan-it.example',
        ])->assertCreated()->json('data.id');

        $poRes = $this->postJson('/api/v1/hr/procurement/orders', [
            'title' => 'Dell Latitude 5440',
            'asset_category' => 'it_equipment',
            'vendor_id' => $vendorId,
            'quantity' => 2,
            'unit_cost' => 75000,
            'justification' => 'New Java hires in Hyderabad',
        ])->assertCreated();

        $poId = $poRes->json('data.id');
        $poRes->assertJsonPath('data.total_amount', 150000);
        $poRes->assertJsonPath('inventory_check.available_in_stock', 0);

        // Advance PO through dept_approved -> budget_approved -> po_issued -> goods_received (auto-registers 2 assets!)
        $this->postJson("/api/v1/hr/procurement/orders/{$poId}/advance")->assertOk()->assertJsonPath('data.status', 'dept_approved');
        $this->postJson("/api/v1/hr/procurement/orders/{$poId}/advance")->assertOk()->assertJsonPath('data.status', 'budget_approved');
        $this->postJson("/api/v1/hr/procurement/orders/{$poId}/advance")->assertOk()->assertJsonPath('data.status', 'po_issued');
        $recvRes = $this->postJson("/api/v1/hr/procurement/orders/{$poId}/advance")->assertOk();
        $recvRes->assertJsonPath('data.status', 'goods_received');
        $this->assertCount(2, $recvRes->json('registered_assets'));

        // 2. Verify Assets list, Assign to Employee, Return to Stock & Immutable Ledger
        $assetsRes = $this->getJson('/api/v1/hr/assets')->assertOk();
        $this->assertSame(2, $assetsRes->json('analytics.total_assets'));
        $assetId = $assetsRes->json('data.0.id');

        $this->postJson("/api/v1/hr/assets/{$assetId}/assign", [
            'employee_user_id' => $this->employee->id,
            'notes' => 'Handed over with charger',
        ])->assertOk()->assertJsonPath('data.status', 'assigned');

        $this->postJson("/api/v1/hr/assets/{$assetId}/return", [
            'condition' => 'good',
            'notes' => 'Returned cleanly',
        ])->assertOk()->assertJsonPath('data.status', 'in_stock');

        $ledgerRes = $this->getJson("/api/v1/hr/assets/{$assetId}")->assertOk();
        $this->assertCount(3, $ledgerRes->json('data.events')); // registered, assigned, returned

        // 3. Employee Recoverables & Year-by-Year Resource Intelligence
        $liabId = $this->postJson('/api/v1/hr/intelligence/liabilities', [
            'user_id' => $this->employee->id,
            'liability_type' => 'salary_advance',
            'original_amount' => 30000,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/hr/intelligence/liabilities/{$liabId}/recover", [
            'amount' => 10000,
        ])->assertOk()
            ->assertJsonPath('data.outstanding_amount', 20000)
            ->assertJsonPath('data.status', 'partially_recovered');

        $intelRes = $this->getJson('/api/v1/hr/intelligence')->assertOk();
        $intelRes->assertJsonPath('kpis.registered_assets', 2);
        $intelRes->assertJsonPath('kpis.asset_book_value', 150000);
        $intelRes->assertJsonPath('kpis.outstanding_recoverables', 20000);
        $this->assertCount(5, $intelRes->json('workforce_yearly'));
        $this->assertCount(5, $intelRes->json('resource_yearly'));
    }

    public function test_onboarding_digital_agreement_signing_and_welcome_kit_journey(): void
    {
        Sanctum::actingAs($this->hrAdmin);

        $checklist = \App\Models\HrChecklist::query()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->employee->id,
            'type' => 'onboarding',
            'title' => 'New Joiner Onboarding — Rohan Java Dev',
            'status' => 'in_progress',
        ]);

        $agreementItem = \App\Models\HrChecklistItem::query()->create([
            'organization_id' => $this->org->id,
            'checklist_id' => $checklist->id,
            'title' => 'Sign Employment & Confidentiality Agreement',
            'assigned_role' => 'hr_admin',
            'verification_rule' => 'human_evidence_required',
            'status' => 'pending',
            'sort_order' => 1,
            'is_completed' => false,
        ]);

        // 1. Pipeline report auto-includes Welcome Kit step
        $pipeRes = $this->getJson("/api/v1/hr/onboarding/{$checklist->id}/pipeline")->assertOk();
        $stepTitles = collect($pipeRes->json('data.steps'))->pluck('title')->all();
        $this->assertTrue(collect($stepTitles)->contains(fn ($t) => str_contains($t, 'Welcome Kit')));

        // 2. Generate tokenized Digital Signature Link
        $linkRes = $this->postJson("/api/v1/hr/onboarding/{$checklist->id}/agreement-link")->assertOk();
        $token = $linkRes->json('data.sign_token');
        $this->assertNotEmpty($token);

        // 3. Public tokenized signing page renders cleanly without login
        $this->get("/onboarding/sign/{$token}")->assertOk()->assertSee('Employment & Confidentiality Agreement');

        // 4. Employee digitally signs -> SHA-256 hash stored, document archived, Agreement step auto-completed!
        $signRes = $this->postJson("/api/v1/hr/public/onboarding/sign/{$token}", [
            'signed_by_name' => 'Rohan Java Dev',
            'consent_accepted' => true,
        ])->assertOk();

        $signRes->assertJsonPath('data.status', 'signed');
        $this->assertNotEmpty($signRes->json('data.document_hash'));
        $this->assertTrue((bool) $agreementItem->fresh()->is_completed);
    }

    public function test_public_hr_demo_request_persists_and_displays_on_super_admin_dashboard(): void
    {
        $res = $this->postJson('/api/v1/hr/public/demo-requests', [
            'full_name' => 'Rajesh Kumar',
            'work_email' => 'rajesh@acme.example',
            'phone' => '+91-9876543210',
            'organization' => 'Acme Technologies Pvt Ltd',
            'demo_datetime' => '2026-12-10T15:30',
        ])->assertCreated();

        $res->assertJsonPath('data.organization_name', 'Acme Technologies Pvt Ltd');
        $this->assertDatabaseHas('hr_demo_requests', [
            'work_email' => 'rajesh@acme.example',
            'organization_name' => 'Acme Technologies Pvt Ltd',
            'status' => 'new',
        ]);

        // Super Admin sees the HR Demo Request right on their dashboard
        $this->actingAs($this->superAdmin)
            ->get('/admin/super/dashboard')
            ->assertOk()
            ->assertSee('Aprilo HR Demo Requests')
            ->assertSee('Acme Technologies Pvt Ltd')
            ->assertSee('Rajesh Kumar');
    }
}
