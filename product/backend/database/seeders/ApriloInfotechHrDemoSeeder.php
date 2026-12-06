<?php

namespace Database\Seeders;

use App\Models\HrCandidate;
use App\Models\HrChecklist;
use App\Models\HrDepartment;
use App\Models\HrEmployeeProfile;
use App\Models\HrJobPosting;
use App\Models\HrResignation;
use App\Models\HrSpecialRequest;
use App\Models\IdCard;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WfhRequest;
use App\Services\Hr\HrAutomationService;
use App\Services\Hr\HrOperationsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ApriloInfotechHrDemoSeeder extends Seeder
{
    public function run(): void
    {
        $hrOps = app(HrOperationsService::class);
        $hrAuto = app(HrAutomationService::class);

        // 1. Create or load Aprilo Infotech organization & attach Aprilo HR SaaS product
        $org = Organization::firstOrCreate(
            ['name' => 'Aprilo Infotech'],
            ['status' => 'active']
        );

        $hrProduct = Product::where('slug', 'aprilo-hr')->first();
        if ($hrProduct) {
            $org->products()->syncWithoutDetaching([
                $hrProduct->id => [
                    'status' => 'active',
                    'expires_at' => now()->addYears(2),
                ],
            ]);

            $hrPlan = Plan::where('product_id', $hrProduct->id)->first();
            if ($hrPlan) {
                Subscription::firstOrCreate(
                    [
                        'organization_id' => $org->id,
                        'product_id' => $hrProduct->id,
                    ],
                    [
                        'plan_id' => $hrPlan->id,
                        'razorpay_subscription_id' => 'sub_aprilo_hr_demo_01',
                        'status' => 'active',
                    ]
                );
            }
        }

        // 2. Ensure default leave types & document templates
        $leaveTypes = $hrOps->ensureDefaultLeaveTypes($org);
        $templates = $hrAuto->ensureDefaultDocumentTemplates($org);
        $cl = $leaveTypes->firstWhere('code', 'CL');
        $sl = $leaveTypes->firstWhere('code', 'SL');

        // 3. Departments
        $deptEng = HrDepartment::firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Engineering'],
            ['code' => 'ENG', 'is_active' => true]
        );
        $deptHr = HrDepartment::firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'HR & People Ops'],
            ['code' => 'HR', 'is_active' => true]
        );
        $deptQa = HrDepartment::firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Product & QA'],
            ['code' => 'QA', 'is_active' => true]
        );
        $deptSupport = HrDepartment::firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Customer Support'],
            ['code' => 'SUP', 'is_active' => true]
        );

        // Roles
        $ownerRole = Role::where('slug', 'owner')->first();
        $hrRole = Role::where('slug', 'hr_admin')->first();
        $mgrRole = Role::where('slug', 'dept_manager')->first();
        $empRole = Role::where('slug', 'employee')->first();

        // 4. Corporate Team Members (Owner, HR, Manager, Developers, QA, New Joiner, Exiting Staff)
        $owner = User::updateOrCreate(
            ['email' => 'owner@apriloinfotech.com'],
            [
                'organization_id' => $org->id,
                'role_id' => $ownerRole?->id,
                'name' => 'Chandan Singh',
                'employee_id' => 'APR-001',
                'password' => Hash::make('password'),
                'role' => 'owner',
                'status' => 'active',
            ]
        );

        $hrManager = User::updateOrCreate(
            ['email' => 'hr@apriloinfotech.com'],
            [
                'organization_id' => $org->id,
                'role_id' => $hrRole?->id,
                'name' => 'Meera Kapoor',
                'employee_id' => 'APR-002',
                'password' => Hash::make('password'),
                'role' => 'hr_admin',
                'status' => 'active',
            ]
        );

        $engManager = User::updateOrCreate(
            ['email' => 'manager@apriloinfotech.com'],
            [
                'organization_id' => $org->id,
                'role_id' => $mgrRole?->id,
                'name' => 'Arjun Mehta',
                'employee_id' => 'APR-003',
                'password' => Hash::make('password'),
                'role' => 'dept_manager',
                'status' => 'active',
            ]
        );

        $deptEng->update(['head_user_id' => $engManager->id]);
        $deptHr->update(['head_user_id' => $hrManager->id]);

        $teamDefs = [
            ['user' => $owner, 'dept' => $deptEng->id, 'mgr' => null, 'title' => 'Founder & Managing Director', 'mode' => 'hybrid', 'status' => 'active', 'joined' => '2024-04-01'],
            ['user' => $hrManager, 'dept' => $deptHr->id, 'mgr' => $owner->id, 'title' => 'Head of HR Operations', 'mode' => 'hybrid', 'status' => 'active', 'joined' => '2025-01-15'],
            ['user' => $engManager, 'dept' => $deptEng->id, 'mgr' => $owner->id, 'title' => 'Engineering Manager', 'mode' => 'hybrid', 'status' => 'active', 'joined' => '2025-02-01'],
        ];

        $staffSpecs = [
            ['email' => 'rohit.dev@apriloinfotech.com', 'name' => 'Rohit Verma', 'emp_id' => 'APR-004', 'dept' => $deptEng->id, 'mgr' => $engManager->id, 'title' => 'Senior Laravel Developer', 'mode' => 'hybrid', 'status' => 'active', 'joined' => '2025-05-10'],
            ['email' => 'priya.dev@apriloinfotech.com', 'name' => 'Priya Nair', 'emp_id' => 'APR-005', 'dept' => $deptEng->id, 'mgr' => $engManager->id, 'title' => 'Frontend Vue.js Engineer', 'mode' => 'remote', 'status' => 'active', 'joined' => '2025-07-01'],
            ['email' => 'neha.qa@apriloinfotech.com', 'name' => 'Neha Joshi', 'emp_id' => 'APR-006', 'dept' => $deptQa->id, 'mgr' => $engManager->id, 'title' => 'QA Automation Engineer', 'mode' => 'hybrid', 'status' => 'active', 'joined' => '2025-09-01'],
            ['email' => 'kabir.dev@apriloinfotech.com', 'name' => 'Kabir Sharma', 'emp_id' => 'APR-007', 'dept' => $deptEng->id, 'mgr' => $engManager->id, 'title' => 'Junior Full-Stack Developer', 'mode' => 'onsite', 'status' => 'probation', 'joined' => now()->subDays(3)->toDateString()],
            ['email' => 'amit.support@apriloinfotech.com', 'name' => 'Amit Tiwari', 'emp_id' => 'APR-008', 'dept' => $deptSupport->id, 'mgr' => $hrManager->id, 'title' => 'Technical Support Specialist', 'mode' => 'onsite', 'status' => 'notice_period', 'joined' => '2025-03-01'],
        ];

        $staffUsers = [];
        foreach ($staffSpecs as $spec) {
            $u = User::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'organization_id' => $org->id,
                    'role_id' => $empRole?->id,
                    'name' => $spec['name'],
                    'employee_id' => $spec['emp_id'],
                    'password' => Hash::make('password'),
                    'role' => 'employee',
                    'status' => 'active',
                ]
            );
            $staffUsers[$spec['emp_id']] = $u;
            $teamDefs[] = [
                'user' => $u,
                'dept' => $spec['dept'],
                'mgr' => $spec['mgr'],
                'title' => $spec['title'],
                'mode' => $spec['mode'],
                'status' => $spec['status'],
                'joined' => $spec['joined'],
            ];
        }

        foreach ($teamDefs as $row) {
            HrEmployeeProfile::updateOrCreate(
                ['user_id' => $row['user']->id],
                [
                    'organization_id' => $org->id,
                    'department_id' => $row['dept'],
                    'manager_id' => $row['mgr'],
                    'designation' => $row['title'],
                    'employment_type' => 'full_time',
                    'work_mode' => $row['mode'],
                    'work_location' => 'Jaunpur / Remote India',
                    'joining_date' => $row['joined'],
                    'employment_status' => $row['status'],
                ]
            );

            $hrOps->ensureUserLeaveBalances($org, $row['user']);

            IdCard::firstOrCreate(
                ['user_id' => $row['user']->id],
                [
                    'organization_id' => $org->id,
                    'card_number' => 'ID-' . $row['user']->employee_id,
                    'issue_date' => $row['joined'],
                    'expiry_date' => now()->addYears(2)->toDateString(),
                    'status' => 'active',
                ]
            );
        }

        $rohit = $staffUsers['APR-004'];
        $priya = $staffUsers['APR-005'];
        $neha = $staffUsers['APR-006'];
        $kabir = $staffUsers['APR-007'];
        $amit = $staffUsers['APR-008'];

        // 5. Sample Leave & WFH Requests
        if (! LeaveRequest::where('organization_id', $org->id)->exists()) {
            LeaveRequest::create([
                'organization_id' => $org->id,
                'user_id' => $rohit->id,
                'leave_type_id' => $cl?->id,
                'start_date' => now()->addDays(4)->toDateString(),
                'end_date' => now()->addDays(5)->toDateString(),
                'days_count' => 2.0,
                'reason' => 'Sister wedding in Lucknow',
                'status' => 'pending',
                'source_channel' => 'web',
            ]);

            LeaveRequest::create([
                'organization_id' => $org->id,
                'user_id' => $neha->id,
                'leave_type_id' => $sl?->id,
                'start_date' => now()->addDays(1)->toDateString(),
                'end_date' => now()->addDays(1)->toDateString(),
                'days_count' => 1.0,
                'reason' => 'Dental appointment & rest',
                'status' => 'pending',
                'source_channel' => 'web',
            ]);
        }

        if (! WfhRequest::where('organization_id', $org->id)->exists()) {
            WfhRequest::create([
                'organization_id' => $org->id,
                'user_id' => $priya->id,
                'date' => now()->addDays(2)->toDateString(),
                'reason' => 'Deep work on Vue 3 HR dashboard sprint',
                'status' => 'pending',
                'source_channel' => 'web',
            ]);
        }

        // 6. Sample Special Requests
        if (! HrSpecialRequest::where('organization_id', $org->id)->exists()) {
            HrSpecialRequest::create([
                'organization_id' => $org->id,
                'user_id' => $rohit->id,
                'request_number' => $hrOps->generateSpecialRequestNumber($org),
                'category' => 'salary_certificate',
                'subject' => 'Salary Certificate for Home Loan Application',
                'description' => 'Need last 3 months salary & employment confirmation letter on company letterhead.',
                'priority' => 'high',
                'status' => 'open',
            ]);

            HrSpecialRequest::create([
                'organization_id' => $org->id,
                'user_id' => $priya->id,
                'request_number' => $hrOps->generateSpecialRequestNumber($org),
                'category' => 'asset_request',
                'subject' => '27-inch External Monitor for Remote Setup',
                'description' => 'Requesting an external display for multi-screen UI development.',
                'priority' => 'normal',
                'status' => 'in_review',
                'assigned_to' => $hrManager->id,
            ]);
        }

        // 7. Sample Onboarding Checklist (Kabir) & Offboarding + Resignation (Amit)
        if (! HrChecklist::where('organization_id', $org->id)->where('type', 'onboarding')->exists()) {
            $onb = $hrAuto->startChecklist($org, $kabir, 'onboarding', $hrManager, now()->addDays(5)->toDateString());
            foreach ($onb->items->take(3) as $item) {
                $hrAuto->toggleChecklistItem($item, $hrManager);
            }
        }

        if (! HrResignation::where('organization_id', $org->id)->exists()) {
            HrResignation::create([
                'organization_id' => $org->id,
                'user_id' => $amit->id,
                'resignation_date' => now()->subDays(10)->toDateString(),
                'last_working_day' => now()->addDays(20)->toDateString(),
                'notice_period_days' => 30,
                'reason' => 'Relocating to Bengaluru for higher studies',
                'status' => 'approved',
                'fnf_status' => 'pending',
                'approved_by' => $hrManager->id,
            ]);
            $hrAuto->startChecklist($org, $amit, 'offboarding', $hrManager, now()->addDays(20)->toDateString());
        }

        // 8. Pre-issue 1 sample NOC letter
        $nocTemplate = $templates->firstWhere('slug', 'noc-letter');
        if ($nocTemplate && ! $org->hasAttribute('seeded_doc') && ! \App\Models\HrIssuedDocument::where('organization_id', $org->id)->exists()) {
            $hrAuto->issueDocument($org, $nocTemplate, $rohit, $hrManager);
        }

        // 9. Sample Hiring Jobs & AI-Scored Candidates
        if (! HrJobPosting::where('organization_id', $org->id)->exists()) {
            $jobDev = HrJobPosting::create([
                'organization_id' => $org->id,
                'department_id' => $deptEng->id,
                'title' => 'Senior Laravel & Vue.js Engineer',
                'slug' => 'senior-laravel-vue-engineer',
                'employment_type' => 'full_time',
                'work_mode' => 'hybrid',
                'location' => 'Remote / India',
                'experience_range' => '3-6 years',
                'salary_range' => '₹10L - ₹16L LPA',
                'skills_required' => ['Laravel', 'Vue.js', 'MySQL', 'REST API', 'Tailwind'],
                'description' => 'Build scalable SaaS modules for Aprilo HR, Support Desk, and AI automation pipelines.',
                'openings_count' => 2,
                'status' => 'open',
                'created_by' => $hrManager->id,
            ]);

            $jobHr = HrJobPosting::create([
                'organization_id' => $org->id,
                'department_id' => $deptHr->id,
                'title' => 'HR Operations Executive',
                'slug' => 'hr-operations-executive',
                'employment_type' => 'full_time',
                'work_mode' => 'onsite',
                'location' => 'Jaunpur, UP',
                'experience_range' => '1-3 years',
                'salary_range' => '₹4L - ₹6.5L LPA',
                'skills_required' => ['Onboarding', 'Payroll', 'Compliance', 'Excel', 'Communication'],
                'description' => 'Manage daily HR compliance, candidate coordination, and employee engagement.',
                'openings_count' => 1,
                'status' => 'open',
                'created_by' => $hrManager->id,
            ]);

            $sampleCandidates = [
                [
                    'job' => $jobDev,
                    'name' => 'Siddharth Rao',
                    'email' => 'siddharth.rao@example.com',
                    'phone' => '+91-9810011223',
                    'current_company' => 'CloudStack India',
                    'experience_years' => 4.5,
                    'expected_ctc' => '₹14 LPA',
                    'stage' => 'interview',
                    'resume_text' => '4.5 years building multi-tenant SaaS apps in Laravel, Vue.js 3, MySQL, REST API, Redis, and Tailwind CSS.',
                ],
                [
                    'job' => $jobDev,
                    'name' => 'Ananya Mishra',
                    'email' => 'ananya.mishra@example.com',
                    'phone' => '+91-9820033445',
                    'current_company' => 'FinEdge Tech',
                    'experience_years' => 3.0,
                    'expected_ctc' => '₹11.5 LPA',
                    'stage' => 'offer',
                    'resume_text' => 'Full-stack engineer experienced in Laravel, Vue.js, MySQL optimization, and REST API design.',
                ],
                [
                    'job' => $jobHr,
                    'name' => 'Pooja Kulkarni',
                    'email' => 'pooja.k@example.com',
                    'phone' => '+91-9830055667',
                    'current_company' => 'PeopleFirst Consultancy',
                    'experience_years' => 2.5,
                    'expected_ctc' => '₹5.5 LPA',
                    'stage' => 'screening',
                    'resume_text' => 'HR executive skilled in Onboarding, Payroll inputs, statutory Compliance (PF/ESIC), Excel reporting, and Communication.',
                ],
            ];

            foreach ($sampleCandidates as $sc) {
                $cand = new HrCandidate([
                    'organization_id' => $org->id,
                    'job_posting_id' => $sc['job']->id,
                    'name' => $sc['name'],
                    'email' => $sc['email'],
                    'phone' => $sc['phone'],
                    'current_company' => $sc['current_company'],
                    'experience_years' => $sc['experience_years'],
                    'expected_ctc' => $sc['expected_ctc'],
                    'resume_text' => $sc['resume_text'],
                    'stage' => $sc['stage'],
                ]);
                $fit = $hrAuto->scoreCandidateFit($sc['job'], $cand);
                $cand->ai_match_score = $fit['score'];
                $cand->ai_summary = $fit['summary'];
                $cand->save();
            }
        }
    }
}
