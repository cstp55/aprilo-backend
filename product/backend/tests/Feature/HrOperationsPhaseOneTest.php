<?php

namespace Tests\Feature;

use App\Models\HrLeaveBalance;
use App\Models\HrLeaveType;
use App\Models\HrSpecialRequest;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Navigation\NavigationService;
use Database\Seeders\ProductsAndPlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrOperationsPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductsAndPlansSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_hr_admin_sees_only_hr_operations_and_no_ecommerce_or_live_chatbox(): void
    {
        $hrAdmin = User::where('email', 'hr@example.com')->firstOrFail();

        // Login lands directly on dedicated HR Dashboard
        $this->post('/admin/login', [
            'email' => 'hr@example.com',
            'password' => 'password',
        ])->assertRedirect(route('admin.hr.dashboard'));

        // Sidebar contains only HR items (no live chat, no widget, no e-commerce)
        $menu = (new NavigationService())->getSidebarMenu($hrAdmin);
        $titles = collect($menu)->flatMap(fn ($group) => collect($group['items'])->pluck('title'))->all();

        $this->assertContains('HR Dashboard', $titles);
        $this->assertContains('Employees & Org', $titles);
        $this->assertContains('Leave Requests', $titles);
        $this->assertContains('WFH Requests', $titles);
        $this->assertContains('Special Requests', $titles);
        $this->assertContains('ID Cards', $titles);

        $this->assertNotContains('Live Agent Chat', $titles);
        $this->assertNotContains('Widget AI & Prompts', $titles);
        $this->assertNotContains('Embed Script (WG)', $titles);
        $this->assertNotContains('E-commerce Dashboard', $titles);
        $this->assertNotContains('Store Connectors', $titles);

        // HR Dashboard renders clean HR workspace without Live Chat Inbox or E-Commerce tabs
        $this->actingAs($hrAdmin)
            ->get(route('admin.hr.dashboard'))
            ->assertOk()
            ->assertSee('HR Operations Dashboard')
            ->assertDontSee('Live Chat Inbox')
            ->assertDontSee('E-Commerce Help')
            ->assertDontSee('CRM Directory');
    }

    public function test_hr_only_owner_can_access_hr_routes_and_redirects_to_hr_dashboard(): void
    {
        $org = Organization::create(['name' => 'HR Only Corp', 'status' => 'active']);
        $ownerRole = Role::where('slug', 'owner')->firstOrFail();
        $hrProduct = Product::where('slug', 'aprilo-hr')->firstOrFail();
        $hrPlan = Plan::where('product_id', $hrProduct->id)->firstOrFail();

        $org->products()->attach($hrProduct->id, [
            'status' => 'active',
            'expires_at' => now()->addYear(),
        ]);
        Subscription::create([
            'organization_id' => $org->id,
            'product_id' => $hrProduct->id,
            'plan_id' => $hrPlan->id,
            'razorpay_subscription_id' => 'hr-only-' . uniqid(),
            'status' => 'active',
        ]);

        $owner = User::create([
            'organization_id' => $org->id,
            'role_id' => $ownerRole->id,
            'name' => 'HR Owner',
            'email' => 'hrowner@example.com',
            'password' => bcrypt('password'),
            'role' => 'owner',
            'status' => 'active',
        ]);

        // Visiting /admin redirects to /admin/hr (not Live Chatbox)
        $this->actingAs($owner)->get('/admin')->assertRedirect(route('admin.hr.dashboard'));

        // All HR routes are accessible (previously returned 403 due to ai_support check)
        $this->actingAs($owner)->get(route('admin.hr.dashboard'))->assertOk();
        $this->actingAs($owner)->get(route('admin.leaves'))->assertOk();
        $this->actingAs($owner)->get(route('admin.wfh'))->assertOk();
        $this->actingAs($owner)->get(route('admin.employees'))->assertOk();
        $this->actingAs($owner)->get(route('admin.hr.requests'))->assertOk();
    }

    public function test_ecommerce_admin_is_blocked_from_hr_routes(): void
    {
        $org = Organization::firstOrFail();
        $ecomRole = Role::where('slug', 'ecommerce_admin')->firstOrFail();

        $ecomAdmin = User::create([
            'organization_id' => $org->id,
            'role_id' => $ecomRole->id,
            'name' => 'Ecom Admin',
            'email' => 'ecom-block@example.com',
            'password' => bcrypt('password'),
            'role' => 'ecommerce_admin',
            'status' => 'active',
        ]);

        $this->actingAs($ecomAdmin)->get(route('admin.hr.dashboard'))->assertForbidden();
        $this->actingAs($ecomAdmin)->get(route('admin.leaves'))->assertForbidden();
        $this->actingAs($ecomAdmin)->get(route('admin.hr.requests'))->assertForbidden();
    }

    public function test_end_to_end_employee_self_service_and_hr_approval_updates_leave_balance(): void
    {
        $hrAdmin = User::where('email', 'hr@example.com')->firstOrFail();

        // 1. HR Admin creates a Department
        $this->actingAs($hrAdmin)
            ->post(route('admin.hr.departments.store'), [
                'name' => 'Engineering',
                'code' => 'ENG',
            ])
            ->assertRedirect(route('admin.employees'));

        // 2. HR Admin adds a new Employee
        $this->actingAs($hrAdmin)
            ->post(route('admin.employees.store'), [
                'name' => 'Rohan Verma',
                'email' => 'rohan.verma@example.com',
                'employee_id' => 'EMP-2026-555',
                'password' => 'secret123',
                'role' => 'employee',
                'designation' => 'Backend Engineer',
                'employment_type' => 'full_time',
                'work_mode' => 'hybrid',
            ])
            ->assertRedirect(route('admin.employees'));

        $employee = User::where('email', 'rohan.verma@example.com')->firstOrFail();
        $casualLeave = HrLeaveType::where('organization_id', $hrAdmin->organization_id)
            ->where('code', 'CL')
            ->firstOrFail();

        // 3. Employee accesses ESS portal & submits Leave + Special Request
        $this->actingAs($employee)
            ->get(route('admin.ess.dashboard'))
            ->assertOk()
            ->assertSee('Rohan Verma')
            ->assertSee('Casual Leave');

        $this->actingAs($employee)
            ->post(route('admin.ess.leaves.store'), [
                'leave_type_id' => $casualLeave->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-11',
                'reason' => 'Family function',
            ])
            ->assertRedirect(route('admin.ess.leaves'));

        $this->actingAs($employee)
            ->post(route('admin.ess.requests.store'), [
                'category' => 'salary_certificate',
                'subject' => 'Salary Certificate for Home Loan',
                'description' => 'Need last 3 months salary certificate.',
                'priority' => 'high',
            ])
            ->assertRedirect(route('admin.ess.requests'));

        $leave = LeaveRequest::where('user_id', $employee->id)->firstOrFail();
        $specialReq = HrSpecialRequest::where('user_id', $employee->id)->firstOrFail();

        $this->assertEquals(2.0, (float) $leave->days_count);
        $this->assertEquals('open', $specialReq->status);

        // 4. HR Admin approves Leave -> balance used_days updates from 0 to 2
        $this->actingAs($hrAdmin)
            ->patch(route('admin.leaves.update', $leave->id), [
                'status' => 'approved',
            ])
            ->assertRedirect(route('admin.leaves'));

        $balance = HrLeaveBalance::where('user_id', $employee->id)
            ->where('leave_type_id', $casualLeave->id)
            ->firstOrFail();
        $this->assertEquals(2.0, (float) $balance->used_days);
        $this->assertEquals(10.0, $balance->remaining_days);

        // 5. HR Admin completes Special Request
        $this->actingAs($hrAdmin)
            ->patch(route('admin.hr.requests.update', $specialReq->id), [
                'status' => 'completed',
                'resolution_notes' => 'Signed PDF sent via email.',
            ])
            ->assertRedirect(route('admin.hr.requests'));

        $specialReq->refresh();
        $this->assertEquals('completed', $specialReq->status);
        $this->assertEquals('Signed PDF sent via email.', $specialReq->resolution_notes);
    }
}
