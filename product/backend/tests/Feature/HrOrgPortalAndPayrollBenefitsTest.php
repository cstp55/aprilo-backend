<?php

namespace Tests\Feature;

use App\Models\HrAsset;
use App\Models\HrAssetEvent;
use App\Models\HrExpenseClaim;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrOrgPortalAndPayrollBenefitsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private User $hrAdminA;
    private User $employeeA;
    private User $hrAdminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $hrRole = Role::query()->where('slug', 'hr_admin')->firstOrFail();
        $empRole = Role::query()->where('slug', 'employee')->firstOrFail();

        $this->orgA = Organization::query()->create(['name' => 'Aprilo Labs', 'slug' => 'aprilo-labs']);
        $this->orgB = Organization::query()->create(['name' => 'Rival Corp', 'slug' => 'rival-corp']);

        $this->hrAdminA = User::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Priya HR',
            'email' => 'priya@aprilolabs.test',
            'password' => bcrypt('secret123'),
            'role_slug' => 'hr_admin',
            'role_id' => $hrRole->id,
        ]);

        $this->employeeA = User::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Rohan Dev',
            'email' => 'rohan@aprilolabs.test',
            'password' => bcrypt('empPass123'),
            'role_slug' => 'employee',
            'role_id' => $empRole->id,
        ]);

        $this->hrAdminB = User::query()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Sam HR',
            'email' => 'sam@rivalcorp.test',
            'password' => bcrypt('secret123'),
            'role_slug' => 'hr_admin',
            'role_id' => $hrRole->id,
        ]);
    }

    public function test_org_portal_employee_login_assets_leaves_expenses_holidays_insurance_and_payslips(): void
    {
        // 1. HR adds Holiday, enrolls Insurance, generates + approves + releases Payslip
        $holidayRes = $this->actingAs($this->hrAdminA)
            ->postJson('/api/v1/hr/holidays', [
                'name' => 'Republic Day',
                'holiday_date' => now()->year . '-01-26',
                'type' => 'national',
                'location' => 'All Locations',
            ])
            ->assertCreated();
        $holidayId = $holidayRes->json('data.id');

        $insRes = $this->actingAs($this->hrAdminA)
            ->postJson('/api/v1/hr/insurances', [
                'user_id' => $this->employeeA->id,
                'provider_name' => 'Star Health Corporate',
                'policy_number' => 'SH-2026-991',
                'plan_name' => 'Family Floater Gold',
                'coverage_type' => 'family_floater',
                'sum_insured' => 500000,
                'employer_premium' => 15000,
                'status' => 'active',
            ])
            ->assertCreated();
        $insuranceId = $insRes->json('data.id');

        $payslipRes = $this->actingAs($this->hrAdminA)
            ->postJson('/api/v1/hr/payslips', [
                'user_id' => $this->employeeA->id,
                'pay_year' => (int) now()->year,
                'pay_month' => 12,
                'tax_regime' => 'new',
                'basic_salary' => 60000,
                'hra' => 24000,
                'special_allowance' => 16000,
                'pf_deduction' => 1800,
                'professional_tax' => 200,
                'tds_tax' => 4500,
            ])
            ->assertCreated()
            ->assertJsonPath('data.gross_pay', 100000)
            ->assertJsonPath('data.total_deductions', 6500)
            ->assertJsonPath('data.net_pay', 93500);
        $payslipId = $payslipRes->json('data.id');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/payslips/{$payslipId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/payslips/{$payslipId}/release")
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        // Assign an asset to Employee A
        $asset = HrAsset::query()->create([
            'organization_id' => $this->orgA->id,
            'asset_code' => 'AST-9001',
            'name' => 'MacBook Pro 14',
            'category' => 'it_equipment',
            'assigned_to_user_id' => $this->employeeA->id,
            'status' => 'assigned',
            'employee_acknowledged' => false,
        ]);

        // 2. Cross-org login rejected on /org/aprilo-labs
        $this->post('/org/aprilo-labs/login', [
            'email' => $this->hrAdminB->email,
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');

        // 3. Employee A logs into /org/aprilo-labs and accesses self-service sections
        $this->post('/org/aprilo-labs/login', [
            'email' => $this->employeeA->email,
            'password' => 'empPass123',
        ])->assertRedirect('/org/aprilo-labs/app');

        $this->actingAs($this->employeeA)
            ->get('/org/aprilo-labs/app?section=payslips')
            ->assertOk()
            ->assertSee('93,500');

        $this->actingAs($this->employeeA)
            ->get('/org/aprilo-labs/app?section=holidays')
            ->assertOk()
            ->assertSee('Republic Day');

        $this->actingAs($this->employeeA)
            ->get('/org/aprilo-labs/app?section=benefits')
            ->assertOk()
            ->assertSee('Star Health Corporate');

        // 4. Employee acknowledges assigned asset -> immutable HrAssetEvent logged
        $this->actingAs($this->employeeA)
            ->post("/org/aprilo-labs/assets/{$asset->id}/acknowledge")
            ->assertRedirect();

        $this->assertTrue((bool) $asset->fresh()->employee_acknowledged);
        $this->assertDatabaseHas('hr_asset_events', [
            'asset_id' => $asset->id,
            'event_type' => 'acknowledged',
            'employee_user_id' => $this->employeeA->id,
        ]);

        // 5. Employee submits leave & extra expense claim via org portal
        $this->actingAs($this->employeeA)
            ->post('/org/aprilo-labs/leaves', [
                'start_date' => now()->addDays(2)->toDateString(),
                'end_date' => now()->addDays(3)->toDateString(),
                'reason' => 'Family travel',
            ])
            ->assertRedirect();

        $this->actingAs($this->employeeA)
            ->post('/org/aprilo-labs/expenses', [
                'title' => 'Client Onsite Cab & Meals',
                'category' => 'travel',
                'expense_date' => now()->toDateString(),
                'amount' => 2450,
                'receipt_reference' => 'UBER-8891',
            ])
            ->assertRedirect();

        $claim = HrExpenseClaim::query()->where('organization_id', $this->orgA->id)->firstOrFail();

        // 6. HR approves and marks expense reimbursed
        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/expenses/{$claim->id}/decide", ['action' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/expenses/{$claim->id}/decide", ['action' => 'reimburse'])
            ->assertOk()
            ->assertJsonPath('data.status', 'reimbursed');

        // 7. Employee can print released payslip
        $this->actingAs($this->employeeA)
            ->get("/org/aprilo-labs/payslips/{$payslipId}/print")
            ->assertOk()
            ->assertSee('93,500');

        // 8. Cross-tenant HR (Org B) gets 403 on Org A's payslip, expense, holiday, and insurance
        $this->actingAs($this->hrAdminB)->postJson("/api/v1/hr/payslips/{$payslipId}/approve")->assertForbidden();
        $this->actingAs($this->hrAdminB)->postJson("/api/v1/hr/expenses/{$claim->id}/decide", ['action' => 'reject'])->assertForbidden();
        $this->actingAs($this->hrAdminB)->deleteJson("/api/v1/hr/holidays/{$holidayId}")->assertForbidden();
        $this->actingAs($this->hrAdminB)->patchJson("/api/v1/hr/insurances/{$insuranceId}", ['status' => 'cancelled'])->assertForbidden();
    }
}
