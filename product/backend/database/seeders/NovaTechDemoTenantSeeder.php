<?php

namespace Database\Seeders;

use App\Models\HrDepartment;
use App\Models\HrEmployeeProfile;
use App\Models\HrJobPosting;
use App\Models\Organization;
use App\Models\OrganizationEntitlement;
use App\Models\OrganizationSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Hr\Connectors\RecruitmentConnectorRegistry;
use App\Services\Hr\RequirementWorkflowService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Dedicated, strictly isolated Fictional Demo Tenant Seeder (PRD v3.0):
 * Organization: NovaTech Solutions Pvt. Ltd. (Hyderabad)
 * - 5 Departments
 * - 48 Fictional Employees
 * - 5 Active Job Postings
 * - Honest Source Connections (Internal Pool + clearly badged Demo Talent Pool + Not-Configured External APIs)
 * - Guided Flagship Requirement: "4 Java Developers (4-7 yrs, Hyderabad, Spring Boot & Microservices)"
 *
 * Never contaminates real customer tenants.
 */
class NovaTechDemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::query()->firstOrCreate(
            ['email' => 'demo@novatech.example'],
            [
                'name' => 'NovaTech Solutions Pvt. Ltd. (Demo)',
                'website' => 'https://demo.novatech.example',
                'country' => 'India',
                'industry' => 'IT & Software Engineering',
                'team_size' => '50-100',
                'timezone' => 'Asia/Kolkata',
                'status' => 'active',
                'plan' => 'enterprise',
            ]
        );

        OrganizationSetting::query()->firstOrCreate(
            ['organization_id' => $org->id],
            [
                'organization_details' => 'NovaTech Solutions Pvt. Ltd. is an isolated fictional Hyderabad IT engineering company used exclusively for Aprilo HR v3.0 product demonstrations.',
            ]
        );

        $hrRole = Role::query()->where('slug', 'hr_admin')->first();
        $empRole = Role::query()->where('slug', 'employee')->first();

        $hrAdmin = User::query()->firstOrCreate(
            ['email' => 'hr.demo@novatech.example'],
            [
                'organization_id' => $org->id,
                'name' => 'Meera Nair (NovaTech HR Lead)',
                'password' => Hash::make('NovaTechDemo#2026'),
                'role' => 'hr_admin',
                'role_id' => $hrRole?->id,
                'status' => 'active',
            ]
        );

        $deptDefinitions = [
            ['name' => 'Platform Engineering', 'code' => 'ENG-PLAT'],
            ['name' => 'Cloud & DevOps', 'code' => 'ENG-CLD'],
            ['name' => 'Product & Design', 'code' => 'PRD-DES'],
            ['name' => 'Enterprise QA', 'code' => 'ENG-QA'],
            ['name' => 'People Operations', 'code' => 'HR-OPS'],
        ];

        $departments = [];
        foreach ($deptDefinitions as $def) {
            $departments[] = HrDepartment::query()->firstOrCreate(
                ['organization_id' => $org->id, 'code' => $def['code']],
                ['name' => $def['name'], 'is_active' => true]
            );
        }

        // Seed 48 fictional employees across 5 departments
        $firstNames = ['Aarav', 'Vihaan', 'Sai', 'Aditya', 'Rohan', 'Kiran', 'Nikhil', 'Siddharth', 'Ananya', 'Priya', 'Kavya', 'Deepika', 'Lakshmi', 'Shreya', 'Divya', 'Pooja'];
        $lastNames = ['Reddy', 'Rao', 'Sharma', 'Verma', 'Kulkarni', 'Naidu', 'Choudhary', 'Deshmukh', 'Iyer', 'Menon', 'Patel', 'Gupta'];
        $designations = ['Senior Java Engineer', 'Staff Backend Engineer', 'Cloud Architect', 'Product Manager', 'QA Automation Lead', 'HR Operations Specialist'];

        for ($i = 1; $i <= 48; $i++) {
            $email = sprintf('emp%02d@novatech.example', $i);
            $name = $firstNames[$i % count($firstNames)] . ' ' . $lastNames[($i * 3) % count($lastNames)];
            $dept = $departments[$i % count($departments)];

            $empUser = User::query()->firstOrCreate(
                ['email' => $email],
                [
                    'organization_id' => $org->id,
                    'name' => $name,
                    'password' => Hash::make('NovaTechEmp#2026'),
                    'role' => 'employee',
                    'role_id' => $empRole?->id,
                    'status' => 'active',
                ]
            );

            HrEmployeeProfile::query()->firstOrCreate(
                ['organization_id' => $org->id, 'user_id' => $empUser->id],
                [
                    'department_id' => $dept->id,
                    'designation' => $designations[$i % count($designations)],
                    'employment_type' => 'full_time',
                    'work_mode' => 'hybrid',
                    'work_location' => 'Hyderabad - HITEC City',
                    'joining_date' => now()->subMonths(6 + ($i % 36))->toDateString(),
                    'employment_status' => 'active',
                ]
            );
        }

        // Seed 5 open jobs
        $jobTitles = [
            'Senior Java Developer (Spring Boot & Microservices)',
            'Staff Cloud Platform Engineer (AWS / Kubernetes)',
            'Principal QA Automation Engineer',
            'Senior Frontend Engineer (Next.js / React)',
            'Technical Recruiter — Engineering Hiring',
        ];
        foreach ($jobTitles as $idx => $title) {
            HrJobPosting::query()->firstOrCreate(
                ['organization_id' => $org->id, 'slug' => Str::slug($title)],
                [
                    'title' => $title,
                    'department_id' => $departments[$idx % count($departments)]->id,
                    'location' => 'Hyderabad (Hybrid)',
                    'employment_type' => 'full_time',
                    'openings_count' => $idx === 0 ? 4 : 2,
                    'status' => 'open',
                    'description' => "Demo requisition for {$title} at NovaTech Solutions Pvt. Ltd., Hyderabad.",
                    'created_by' => $hrAdmin->id,
                ]
            );
        }

        // Ensure honest connectors & seed guided 4-Java-developer requirement if not yet created
        $registry = app(RecruitmentConnectorRegistry::class);
        $connections = $registry->ensureDefaultConnections($org);

        $workflow = app(RequirementWorkflowService::class);
        if ($org->id && \App\Models\HrHiringRequirement::query()->where('organization_id', $org->id)->count() === 0) {
            $req = $workflow->createRequirement($org, $hrAdmin, [
                'raw_prompt' => 'I need four Java developers with 4-7 years of experience in Hyderabad, with Spring Boot and Microservices.',
                'department_id' => $departments[0]->id,
            ]);
            $workflow->submitClarifications($req, [
                'budget_range' => '18–26 LPA',
                'notice_period' => 'Up to 30 days',
                'work_mode' => 'Hybrid (3 days/week)',
            ], [
                'salary_min' => 1800000,
                'salary_max' => 2600000,
                'notice_period_preference' => 'Up to 30 days',
                'work_mode' => 'hybrid',
            ]);
            $workflow->approveRequirement($req, $hrAdmin, 'Approved for Q4 Platform Engineering expansion.');

            $demoConn = $connections->firstWhere('provider_key', 'demo_talent_pool');
            if ($demoConn) {
                $workflow->runSourcing($req, $hrAdmin, [$demoConn->id]);
            }
        }
    }
}
