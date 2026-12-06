<?php

namespace Database\Seeders;

use App\Models\HrApplication;
use App\Models\HrCandidate;
use App\Models\HrChecklist;
use App\Models\HrDepartment;
use App\Models\HrJobPosting;
use App\Models\HrOffer;
use App\Models\HrWorkflowDefinition;
use App\Models\Organization;
use App\Models\User;
use App\Services\Hr\HrAutomationService;
use App\Services\Hr\InterviewService;
use App\Services\Hr\OfferService;
use App\Services\Hr\OnboardingVerificationService;
use App\Services\Hr\RecruitmentPipelineService;
use App\Services\Hr\WorkflowAutomationService;
use Illuminate\Database\Seeder;

class HrRichDemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $pipeline = app(RecruitmentPipelineService::class);
        $interviews = app(InterviewService::class);
        $offers = app(OfferService::class);
        $verifications = app(OnboardingVerificationService::class);
        $workflows = app(WorkflowAutomationService::class);
        $hrAuto = app(HrAutomationService::class);

        $orgs = Organization::whereIn('name', ['Aprilo Infotech', 'Demo Company'])->get();

        foreach ($orgs as $org) {
            $hrUser = User::where('organization_id', $org->id)
                ->whereIn('role', ['hr_admin', 'owner'])
                ->first();

            if (! $hrUser) {
                continue;
            }

            $deptEng = HrDepartment::firstOrCreate(
                ['organization_id' => $org->id, 'name' => 'Engineering'],
                ['code' => 'ENG', 'is_active' => true]
            );
            $deptCloud = HrDepartment::firstOrCreate(
                ['organization_id' => $org->id, 'name' => 'Cloud & DevOps'],
                ['code' => 'OPS', 'is_active' => true]
            );

            // 1. Flagship Demo Requisition: 3 Java Developers (Spring Boot & Microservices)
            $javaJob = HrJobPosting::firstOrCreate(
                ['organization_id' => $org->id, 'slug' => 'java-developer-spring-boot'],
                [
                    'department_id' => $deptEng->id,
                    'title' => 'Java Developer (Spring Boot & Microservices)',
                    'employment_type' => 'full_time',
                    'work_mode' => 'hybrid',
                    'location' => 'Bengaluru / Remote India',
                    'experience_range' => '3-6 years',
                    'salary_range' => '₹12L - ₹18L LPA',
                    'currency' => 'INR',
                    'skills_required' => ['Java', 'Spring Boot', 'Microservices', 'MySQL', 'Kubernetes', 'Kafka'],
                    'description' => 'Hiring 3 Java Backend Engineers to build high-throughput microservices, REST APIs, and distributed event pipelines.',
                    'openings_count' => 3,
                    'status' => 'published',
                    'approval_status' => 'approved',
                    'approved_by' => $hrUser->id,
                    'approved_at' => now()->subDays(5),
                    'published_at' => now()->subDays(5),
                    'created_by' => $hrUser->id,
                ]
            );

            $devopsJob = HrJobPosting::firstOrCreate(
                ['organization_id' => $org->id, 'slug' => 'cloud-devops-engineer'],
                [
                    'department_id' => $deptCloud->id,
                    'title' => 'Cloud & DevOps Engineer',
                    'employment_type' => 'full_time',
                    'work_mode' => 'remote',
                    'location' => 'Remote India',
                    'experience_range' => '3-5 years',
                    'salary_range' => '₹14L - ₹20L LPA',
                    'currency' => 'INR',
                    'skills_required' => ['Kubernetes', 'Docker', 'AWS', 'Terraform', 'CI/CD'],
                    'description' => 'Own Kubernetes clusters, CI/CD automation, and zero-downtime cloud deployments.',
                    'openings_count' => 2,
                    'status' => 'published',
                    'approval_status' => 'approved',
                    'approved_by' => $hrUser->id,
                    'approved_at' => now()->subDays(4),
                    'published_at' => now()->subDays(4),
                    'created_by' => $hrUser->id,
                ]
            );

            // 2. Seed Rich AI-Scored Candidate Pipeline for 3 Java Developers + DevOps
            if (HrApplication::where('organization_id', $org->id)->where('job_posting_id', $javaJob->id)->count() < 5) {
                $javaCandidates = [
                    [
                        'name' => 'Archana Deshmukh',
                        'email' => 'archana.java@' . strtolower(str_replace(' ', '', $org->name)) . '.demo',
                        'phone' => '+91-9811100001',
                        'location' => 'Bengaluru, India',
                        'company' => 'Razorpay',
                        'exp' => 5.5,
                        'ctc' => '₹17 LPA',
                        'notice' => 30,
                        'source' => 'linkedin',
                        'stage' => 'offer_sent',
                        'skills' => ['Java', 'Spring Boot', 'Microservices', 'MySQL', 'Kafka', 'Kubernetes'],
                        'resume' => 'B.Tech CS. 5.5 years in Java 17, Spring Boot, Microservices, Kafka, MySQL, and Kubernetes in FinTech.',
                    ],
                    [
                        'name' => 'Rajeshwar Iyer',
                        'email' => 'rajeshwar.java@' . strtolower(str_replace(' ', '', $org->name)) . '.demo',
                        'phone' => '+91-9811100002',
                        'location' => 'Hyderabad, India',
                        'company' => 'Swiggy Tech',
                        'exp' => 4.5,
                        'ctc' => '₹15.5 LPA',
                        'notice' => 15,
                        'source' => 'naukri',
                        'stage' => 'technical_interview',
                        'skills' => ['Java', 'Spring Boot', 'Microservices', 'MySQL', 'Kafka'],
                        'resume' => 'B.E. Software Engineering. 4.5 years Java, Spring Boot, Microservices, MySQL, and Kafka event streams.',
                    ],
                    [
                        'name' => 'Nikhil Srivastava',
                        'email' => 'nikhil.java@' . strtolower(str_replace(' ', '', $org->name)) . '.demo',
                        'phone' => '+91-9811100003',
                        'location' => 'Pune, India',
                        'company' => 'TCS Digital',
                        'exp' => 4.0,
                        'ctc' => '₹14 LPA',
                        'notice' => 30,
                        'source' => 'naukri',
                        'stage' => 'shortlisted',
                        'skills' => ['Java', 'Spring Boot', 'Microservices', 'MySQL'],
                        'resume' => 'MCA graduate. 4 years experience building Java Spring Boot REST APIs, Microservices, and MySQL databases.',
                    ],
                    [
                        'name' => 'Meenakshi Pillai',
                        'email' => 'meenakshi.java@' . strtolower(str_replace(' ', '', $org->name)) . '.demo',
                        'phone' => '+91-9811100004',
                        'location' => 'Chennai, India',
                        'company' => 'Zoho Corp',
                        'exp' => 3.5,
                        'ctc' => '₹13 LPA',
                        'notice' => 45,
                        'source' => 'career_page',
                        'stage' => 'interview_scheduled',
                        'skills' => ['Java', 'Spring Boot', 'MySQL', 'Kafka'],
                        'resume' => 'B.Tech IT. 3.5 years core Java, Spring Boot, MySQL query tuning, and Kafka consumer pipelines.',
                    ],
                    [
                        'name' => 'Deepak Choudhary',
                        'email' => 'deepak.java@' . strtolower(str_replace(' ', '', $org->name)) . '.demo',
                        'phone' => '+91-9811100005',
                        'location' => 'Noida, India',
                        'company' => 'HCL Tech',
                        'exp' => 2.5,
                        'ctc' => '₹10 LPA',
                        'notice' => 60,
                        'source' => 'indeed',
                        'stage' => 'screening',
                        'skills' => ['Java', 'MySQL'],
                        'resume' => 'B.Sc CS. 2.5 years Java backend maintenance and MySQL reporting.',
                    ],
                ];

                $createdApps = [];
                foreach ($javaCandidates as $c) {
                    $cand = HrCandidate::firstOrCreate(
                        ['organization_id' => $org->id, 'email' => $c['email']],
                        [
                            'job_posting_id' => $javaJob->id,
                            'name' => $c['name'],
                            'normalized_email' => strtolower($c['email']),
                            'phone' => $c['phone'],
                            'normalized_phone' => preg_replace('/\D+/', '', $c['phone']),
                            'location' => $c['location'],
                            'current_company' => $c['company'],
                            'experience_years' => $c['exp'],
                            'notice_period_days' => $c['notice'],
                            'expected_ctc' => $c['ctc'],
                            'source' => $c['source'],
                            'skills' => $c['skills'],
                            'resume_text' => $c['resume'],
                            'stage' => $c['stage'],
                        ]
                    );

                    $app = HrApplication::where('job_posting_id', $javaJob->id)->where('candidate_id', $cand->id)->first();
                    if (! $app) {
                        $app = $pipeline->createApplication($javaJob, $cand, $hrUser, [
                            'source' => $c['source'],
                            'stage' => $c['stage'],
                            'reason' => "Imported from {$c['source']} for Java Developer (3 openings)",
                        ]);
                        $pipeline->screenApplication($app, $hrUser);
                    }
                    $createdApps[$c['stage']] = $app;
                }

                // Add DevOps candidate too
                $devCand = HrCandidate::firstOrCreate(
                    ['organization_id' => $org->id, 'email' => 'nina.devops@' . strtolower(str_replace(' ', '', $org->name)) . '.demo'],
                    [
                        'job_posting_id' => $devopsJob->id,
                        'name' => 'Nina Banerjee',
                        'normalized_email' => 'nina.devops@' . strtolower(str_replace(' ', '', $org->name)) . '.demo',
                        'phone' => '+91-9811100009',
                        'location' => 'Mumbai, India',
                        'current_company' => 'Freshworks',
                        'experience_years' => 5.0,
                        'notice_period_days' => 30,
                        'expected_ctc' => '₹19 LPA',
                        'source' => 'linkedin',
                        'skills' => ['Kubernetes', 'Docker', 'AWS', 'Terraform', 'CI/CD'],
                        'resume_text' => 'B.Tech. 5 years AWS, Kubernetes, Docker, Terraform, and GitHub Actions CI/CD.',
                        'stage' => 'interview_scheduled',
                    ]
                );
                if (! HrApplication::where('job_posting_id', $devopsJob->id)->where('candidate_id', $devCand->id)->exists()) {
                    $devApp = $pipeline->createApplication($devopsJob, $devCand, $hrUser, ['source' => 'linkedin', 'stage' => 'interview_scheduled']);
                    $pipeline->screenApplication($devApp, $hrUser);
                }

                // 3. Schedule 2 Live Interviews + Submit 1 Scorecard
                if (isset($createdApps['technical_interview'])) {
                    $iv1 = $interviews->schedule($createdApps['technical_interview'], [
                        'round_name' => 'Java Microservices Architecture Round',
                        'mode' => 'video',
                        'meeting_link' => 'https://meet.google.com/aprilo-java-r1',
                        'scheduled_at' => now()->addDay()->setTime(11, 30)->toDateTimeString(),
                        'duration_minutes' => 60,
                        'timezone' => 'Asia/Kolkata',
                        'interviewer_ids' => [$hrUser->id],
                    ], $hrUser);
                    $interviews->submitFeedback($iv1, [
                        'overall_rating' => 5,
                        'recommendation' => 'strong_yes',
                        'strengths' => 'Strong Spring Boot, Kafka partitioning, and MySQL indexing depth.',
                    ], $hrUser);
                }

                if (isset($createdApps['interview_scheduled'])) {
                    $interviews->schedule($createdApps['interview_scheduled'], [
                        'round_name' => 'Core Java Coding Round',
                        'mode' => 'video',
                        'meeting_link' => 'https://meet.google.com/aprilo-java-r2',
                        'scheduled_at' => now()->addDays(2)->setTime(15, 0)->toDateTimeString(),
                        'duration_minutes' => 45,
                        'timezone' => 'Asia/Kolkata',
                        'interviewer_ids' => [$hrUser->id],
                    ], $hrUser);
                }

                // 4. Create 1 Approved+Sent Offer & 1 Pending Approval Offer
                if (isset($createdApps['offer_sent']) && ! HrOffer::where('application_id', $createdApps['offer_sent']->id)->exists()) {
                    $off1 = $offers->createDraft($createdApps['offer_sent'], [
                        'designation' => 'Senior Java Developer',
                        'compensation_json' => ['base_salary' => 1450000, 'variable_bonus' => 250000, 'total_ctc' => 1700000],
                        'currency' => 'INR',
                        'joining_date' => now()->addDays(30)->toDateString(),
                    ], $hrUser);
                    $offers->submitForApproval($off1);
                    $offers->decideApproval($off1, 'approved', $hrUser, 'Approved for Java 3-hire sprint.');
                    $offers->sendOffer($off1, $hrUser);
                }

                if (isset($createdApps['technical_interview']) && ! HrOffer::where('application_id', $createdApps['technical_interview']->id)->exists()) {
                    $off2 = $offers->createDraft($createdApps['technical_interview'], [
                        'designation' => 'Java Backend Engineer',
                        'compensation_json' => ['base_salary' => 1320000, 'variable_bonus' => 230000, 'total_ctc' => 1550000],
                        'currency' => 'INR',
                        'joining_date' => now()->addDays(20)->toDateString(),
                    ], $hrUser);
                    $offers->submitForApproval($off2);
                }
            }

            // 5. Seed Active Workflow Automation & Execution History
            if (! HrWorkflowDefinition::where('organization_id', $org->id)->exists()) {
                $wf = HrWorkflowDefinition::create([
                    'organization_id' => $org->id,
                    'name' => 'Auto-Triage New Java & Engineering Applicants',
                    'trigger_event' => 'candidate_applied',
                    'conditions_json' => ['work_mode' => 'hybrid'],
                    'actions_json' => [
                        ['type' => 'create_task', 'title' => 'Review AI score for {{candidate_name}}', 'sla_hours' => 12],
                        ['type' => 'log_notification', 'channel' => 'whatsapp', 'message' => 'Sent interview slot invite to {{candidate_name}}'],
                    ],
                    'is_active' => true,
                    'version' => 1,
                    'created_by' => $hrUser->id,
                ]);

                $workflows->dispatchEvent(
                    $org->id,
                    'candidate_applied',
                    "demo-seed-{$org->id}-1",
                    ['work_mode' => 'hybrid', 'candidate_name' => 'Archana Deshmukh', 'recruiter_id' => $hrUser->id]
                );
            }

            // 6. Seed Verifiable Onboarding eKYC State (PAN verified + Aadhaar pending human review)
            $onbChecklist = HrChecklist::where('organization_id', $org->id)->where('type', 'onboarding')->first();
            if (! $onbChecklist) {
                $emp = User::where('organization_id', $org->id)->where('role', 'employee')->first();
                if ($emp) {
                    $onbChecklist = $hrAuto->startChecklist($org, $emp, 'onboarding', $hrUser);
                }
            }

            if ($onbChecklist && $onbChecklist->user) {
                // Ensure items have verification_rule
                $rules = ['kyc_pan_verified', 'kyc_aadhaar_verified', 'offer_letter_issued', 'human_evidence_required', 'id_card_active', 'human_evidence_required'];
                foreach ($onbChecklist->items->values() as $idx => $item) {
                    if (! $item->verification_rule) {
                        $item->update(['verification_rule' => $rules[$idx] ?? 'human_evidence_required']);
                    }
                }

                // Submit & verify PAN, submit Aadhaar as pending_review so HR sees a real live eKYC review gate!
                try {
                    $pan = $verifications->submitVerification($org, $onbChecklist->user, 'pan', 'ABCDE1234F', null, $hrUser, $onbChecklist);
                    $verifications->reviewVerification($pan, 'verified', $hrUser, 'Verified against original PAN copy.');
                    $verifications->submitVerification($org, $onbChecklist->user, 'aadhaar', '456789123456', null, $hrUser, $onbChecklist);
                } catch (\Throwable) {
                    // Ignore if already seeded
                }
            }
        }
    }
}
