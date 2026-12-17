<?php

namespace Database\Seeders;

use App\Models\HrApplication;
use App\Models\HrAsset;
use App\Models\HrAssetEvent;
use App\Models\HrCandidate;
use App\Models\HrDepartment;
use App\Models\HrEmployeeInsurance;
use App\Models\HrExpenseClaim;
use App\Models\HrHoliday;
use App\Models\HrInterview;
use App\Models\HrJobPosting;
use App\Models\HrLeaveBalance;
use App\Models\HrLeaveType;
use App\Models\HrOrganizationSetting;
use App\Models\HrPayslip;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeds sample HR Admin, Employee, and Candidate portal logins + live payroll/asset/holiday/insurance data
 * onto the SINGLE canonical "Aprilo Infotech" organization (never duplicates organizations).
 */
class ApriloInfotechPortalDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        // Reuse existing "Aprilo Infotech" organization (case-insensitive / slug match) — NEVER duplicate!
        $org = Organization::query()
            ->get()
            ->first(fn (Organization $o) => in_array(Str::slug($o->name), ['aprilo-infotech', 'apriloinfotech'], true));

        if (! $org) {
            $org = Organization::query()->create([
                'name' => 'Aprilo Infotech',
                'email' => 'contact@apriloinfotech.com',
                'website' => 'https://apriloinfotech.com',
                'country' => 'India',
                'industry' => 'Enterprise AI & SaaS',
                'team_size' => '50-100',
                'timezone' => 'Asia/Kolkata',
                'status' => 'active',
                'plan' => 'enterprise',
            ]);
        }

        HrOrganizationSetting::query()->firstOrCreate(
            ['organization_id' => $org->id],
            [
                'company_display_name' => 'Aprilo Infotech',
                'company_tagline' => 'AI-Native Enterprise Operations & Talent Portal',
                'primary_color' => '#059669',
                'secondary_color' => '#0f172a',
                'company_address' => 'HITEC City, Hyderabad, Telangana, India',
                'subscription_status' => 'active',
            ]
        );

        $hrRole = Role::query()->where('slug', 'hr_admin')->firstOrFail();
        $empRole = Role::query()->where('slug', 'employee')->firstOrFail();

        // 1. Sample HR Admin Login
        $hrAdmin = User::query()->updateOrCreate(
            ['email' => 'hr@apriloinfotech.com'],
            [
                'organization_id' => $org->id,
                'name' => 'Ananya HR Admin',
                'password' => Hash::make('ApriloHr@2026'),
                'role' => 'hr_admin',
                'role_id' => $hrRole->id,
            ]
        );

        // 2. Sample Employee Login
        $employee = User::query()->updateOrCreate(
            ['email' => 'employee@apriloinfotech.com'],
            [
                'organization_id' => $org->id,
                'name' => 'Karthik Rao',
                'password' => Hash::make('ApriloEmp@2026'),
                'role' => 'employee',
                'role_id' => $empRole->id,
            ]
        );

        // Department + Leave Types + Leave Balance
        $dept = HrDepartment::query()->firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Engineering'],
            ['code' => 'ENG']
        );

        $annualLeave = HrLeaveType::query()->firstOrCreate(
            ['organization_id' => $org->id, 'code' => 'AL'],
            ['name' => 'Annual Leave', 'annual_quota' => 18, 'is_paid' => true, 'is_active' => true]
        );

        HrLeaveBalance::query()->updateOrCreate(
            [
                'organization_id' => $org->id,
                'user_id' => $employee->id,
                'leave_type_id' => $annualLeave->id,
                'year' => (int) now()->year,
            ],
            [
                'allocated_days' => 18,
                'used_days' => 4,
            ]
        );

        // Holidays
        $holidays = [
            ['name' => 'Republic Day', 'date' => now()->year . '-01-26', 'type' => 'national'],
            ['name' => 'Independence Day', 'date' => now()->year . '-08-15', 'type' => 'national'],
            ['name' => 'Diwali', 'date' => now()->year . '-11-08', 'type' => 'national'],
            ['name' => 'Christmas Day', 'date' => now()->year . '-12-25', 'type' => 'company'],
        ];
        foreach ($holidays as $h) {
            HrHoliday::query()->firstOrCreate(
                ['organization_id' => $org->id, 'holiday_date' => $h['date'], 'name' => $h['name']],
                [
                    'year' => (int) now()->year,
                    'type' => $h['type'],
                    'location' => 'Hyderabad / All Locations',
                    'is_optional' => false,
                    'created_by' => $hrAdmin->id,
                ]
            );
        }

        // Assigned Asset
        $asset = HrAsset::query()->firstOrCreate(
            ['organization_id' => $org->id, 'asset_code' => 'AST-APR-101'],
            [
                'department_id' => $dept->id,
                'assigned_to_user_id' => $employee->id,
                'name' => 'MacBook Pro 14 M3 Pro',
                'category' => 'it_equipment',
                'manufacturer' => 'Apple',
                'model_name' => 'MacBook Pro 14',
                'serial_number' => 'C02APRILO2026',
                'purchase_date' => now()->subMonths(4)->toDateString(),
                'purchase_cost' => 189000,
                'current_book_value' => 165000,
                'condition' => 'new',
                'status' => 'assigned',
                'assigned_at' => now()->subMonths(3),
                'employee_acknowledged' => false,
            ]
        );

        if (! HrAssetEvent::query()->where('asset_id', $asset->id)->exists()) {
            HrAssetEvent::query()->create([
                'organization_id' => $org->id,
                'asset_id' => $asset->id,
                'actor_user_id' => $hrAdmin->id,
                'employee_user_id' => $employee->id,
                'event_type' => 'assigned',
                'from_status' => 'in_stock',
                'to_status' => 'assigned',
                'notes' => 'Assigned during onboarding.',
            ]);
        }

        // Insurance Policy
        HrEmployeeInsurance::query()->firstOrCreate(
            ['organization_id' => $org->id, 'user_id' => $employee->id, 'policy_number' => 'APR-INS-2026-01'],
            [
                'provider_name' => 'HDFC ERGO Corporate Health',
                'plan_name' => 'Group Family Floater Platinum',
                'coverage_type' => 'family_floater',
                'sum_insured' => 500000,
                'employer_premium' => 16000,
                'employee_premium' => 0,
                'effective_from' => now()->startOfYear()->toDateString(),
                'effective_to' => now()->endOfYear()->toDateString(),
                'status' => 'active',
                'managed_by' => $hrAdmin->id,
            ]
        );

        // Released Payslip
        HrPayslip::query()->updateOrCreate(
            [
                'organization_id' => $org->id,
                'user_id' => $employee->id,
                'pay_year' => (int) now()->year,
                'pay_month' => (int) now()->month,
            ],
            [
                'payslip_number' => 'PAY-' . now()->format('Ym') . '-1001',
                'tax_regime' => 'new',
                'basic_salary' => 65000,
                'hra' => 26000,
                'special_allowance' => 19000,
                'bonus_or_reimbursements' => 5000,
                'gross_pay' => 115000,
                'pf_deduction' => 1800,
                'professional_tax' => 200,
                'tds_tax' => 6200,
                'other_deductions' => 0,
                'total_deductions' => 8200,
                'net_pay' => 106800,
                'working_days' => 22,
                'paid_days' => 22,
                'status' => 'released',
                'created_by' => $hrAdmin->id,
                'approved_by' => $hrAdmin->id,
                'approved_at' => now()->subDay(),
                'released_at' => now(),
            ]
        );

        // Pending Expense Claim
        HrExpenseClaim::query()->firstOrCreate(
            ['organization_id' => $org->id, 'claim_number' => 'EXP-APR-101'],
            [
                'user_id' => $employee->id,
                'title' => 'Client Demo Travel & Cab',
                'category' => 'travel',
                'expense_date' => now()->subDays(2)->toDateString(),
                'amount' => 3200,
                'receipt_reference' => 'UBER-HYD-2026',
                'status' => 'pending',
            ]
        );

        // 3. Sample Candidate Login (with HR-generated password, job, application & interview)
        $job = HrJobPosting::query()->firstOrCreate(
            ['organization_id' => $org->id, 'slug' => 'senior-java-spring-boot-developer'],
            [
                'department_id' => $dept->id,
                'title' => 'Senior Java Developer (Spring Boot & Microservices)',
                'description' => 'Build scalable distributed microservices with Java, Spring Boot, Kafka, and MySQL.',
                'location' => 'Hyderabad, India',
                'work_mode' => 'hybrid',
                'experience_range' => '4-7 years',
                'skills_required' => ['Java', 'Spring Boot', 'Microservices', 'MySQL', 'Kubernetes'],
                'status' => 'published',
            ]
        );

        $candidate = HrCandidate::query()->updateOrCreate(
            ['organization_id' => $org->id, 'normalized_email' => 'candidate@apriloinfotech.com'],
            [
                'job_posting_id' => $job->id,
                'name' => 'Aarav Sharma',
                'email' => 'candidate@apriloinfotech.com',
                'portal_password' => Hash::make('Candidate@2026'),
                'portal_must_change_password' => true,
                'portal_password_generated_at' => now(),
                'phone' => '+91-9876543210',
                'normalized_phone' => '919876543210',
                'location' => 'Hyderabad, India',
                'current_company' => 'CloudScale Systems',
                'experience_years' => 5.5,
                'skills' => ['Java', 'Spring Boot', 'Microservices', 'MySQL'],
                'stage' => 'interview',
                'ai_match_score' => 92,
                'ai_fit_category' => 'best_fit',
            ]
        );

        $application = HrApplication::query()->firstOrCreate(
            [
                'organization_id' => $org->id,
                'job_posting_id' => $job->id,
                'candidate_id' => $candidate->id,
            ],
            [
                'stage' => 'interview_scheduled',
                'tracking_token' => 'APR-TRK-' . strtoupper(Str::random(8)),
            ]
        );

        HrInterview::query()->firstOrCreate(
            [
                'organization_id' => $org->id,
                'application_id' => $application->id,
                'round_name' => 'Technical System Design Round',
            ],
            [
                'mode' => 'video',
                'meeting_link' => 'https://meet.google.com/aprilo-java-round',
                'scheduled_at' => now()->addDays(2)->setTime(15, 0),
                'status' => 'scheduled',
            ]
        );
    }
}
