<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProductsAndPlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrV2SprintTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductsAndPlansSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_direct_company_job_approval_duplicate_detection_weighted_screening_and_stage_history(): void
    {
        $org = Organization::create(['name' => 'Direct Tech Pvt Ltd', 'status' => 'active']);
        $recruiterRole = Role::where('slug', 'hr_recruiter')->firstOrFail();
        $mgrRole = Role::where('slug', 'recruitment_manager')->firstOrFail();

        $recruiter = User::create([
            'organization_id' => $org->id,
            'role_id' => $recruiterRole->id,
            'name' => 'Riya Recruiter',
            'email' => 'riya@directtech.test',
            'password' => bcrypt('password'),
            'role' => 'hr_recruiter',
            'status' => 'active',
        ]);

        $manager = User::create([
            'organization_id' => $org->id,
            'role_id' => $mgrRole->id,
            'name' => 'Karan Manager',
            'email' => 'karan@directtech.test',
            'password' => bcrypt('password'),
            'role' => 'recruitment_manager',
            'status' => 'active',
        ]);

        // 1. Recruiter creates Draft Job, edits it (revision 2), submits for approval
        Sanctum::actingAs($recruiter);

        $job = $this->postJson('/api/v1/hr/jobs', [
            'title' => 'Staff Laravel Architect',
            'employment_type' => 'full_time',
            'work_mode' => 'hybrid',
            'location' => 'Bengaluru',
            'salary_range' => '24L - 32L',
            'currency' => 'INR',
            'skills_required' => ['Laravel', 'MySQL', 'Redis', 'Docker'],
            'scoring_weights' => [
                'required_skills' => 40,
                'relevant_experience' => 25,
                'domain_knowledge' => 15,
                'education_certifications' => 10,
                'other_criteria' => 10,
            ],
            'description' => 'Lead backend architecture for multi-tenant SaaS.',
        ])->assertCreated()->json('data');

        $this->assertEquals('draft', $job['status']);
        $this->assertEquals(1, $job['revision_number']);

        $updated = $this->putJson("/api/v1/hr/jobs/{$job['id']}", [
            'openings_count' => 2,
        ])->assertOk()->json('data');
        $this->assertEquals(2, $updated['revision_number']);

        $this->postJson("/api/v1/hr/jobs/{$job['id']}/submit-approval")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        // Recruiter cannot approve/publish
        $this->postJson("/api/v1/hr/jobs/{$job['id']}/publish")->assertForbidden();

        // 2. Recruitment Manager approves & publishes
        Sanctum::actingAs($manager);
        $this->postJson("/api/v1/hr/jobs/{$job['id']}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.approval_status', 'approved');

        // 3. Recruiter registers candidate + duplicate detection flags second entry without auto-merging
        Sanctum::actingAs($recruiter);
        $cand1 = $this->postJson('/api/v1/hr/candidates', [
            'name' => 'Aarav Kulkarni',
            'email' => 'Aarav.K@Example.com',
            'phone' => '+91-98765-43210',
            'experience_years' => 5,
            'notice_period_days' => 30,
            'skills' => ['Laravel', 'MySQL', 'Redis'],
            'resume_text' => 'B.Tech graduate with 5 years experience building Laravel, MySQL, and Redis multi-tenant systems.',
        ])->assertCreated();
        $this->assertCount(0, $cand1->json('potential_duplicates'));

        $cand2 = $this->postJson('/api/v1/hr/candidates', [
            'name' => 'Aarav K (Duplicate)',
            'email' => 'aarav.k@example.com',
            'phone' => '919876543210',
        ])->assertCreated();
        $this->assertCount(1, $cand2->json('potential_duplicates'));

        // 4. Create Application, run configurable 5-criteria AI screening, transition pipeline & inspect audit history
        $candidateId = $cand1->json('data.id');
        $app = $this->postJson('/api/v1/hr/applications', [
            'job_posting_id' => $job['id'],
            'candidate_id' => $candidateId,
        ])->assertCreated()->json('data');

        $screening = $this->postJson("/api/v1/hr/applications/{$app['id']}/screen")
            ->assertCreated()
            ->json('data');

        $this->assertEquals('v2.0-weighted', $screening['scoring_version']);
        $this->assertEquals(40, $screening['weights_used']['required_skills']);
        $this->assertContains('Laravel', $screening['matched_skills']);
        $this->assertContains('Docker', $screening['missing_skills']);
        $this->assertNotEmpty($screening['screening_questions']);

        $this->postJson("/api/v1/hr/applications/{$app['id']}/stage", [
            'stage' => 'shortlisted',
            'reason' => 'Strong Laravel + Redis background',
        ])->assertOk()->assertJsonPath('data.stage', 'shortlisted');

        $this->postJson("/api/v1/hr/applications/{$app['id']}/stage", [
            'stage' => 'technical_interview',
            'reason' => 'Round 1 scheduled with Tech Lead',
        ])->assertOk()->assertJsonPath('data.stage', 'technical_interview');

        $history = $this->getJson("/api/v1/hr/applications/{$app['id']}/history")
            ->assertOk()
            ->json('data');

        $this->assertCount(3, $history);
        $this->assertEquals(['applied', 'shortlisted', 'technical_interview'], array_column($history, 'to_stage'));
    }

    public function test_multi_client_consultancy_scoping_and_zero_cross_tenant_leakage(): void
    {
        $consultancyOrg = Organization::create(['name' => 'Apex Talent Consultancy', 'status' => 'active']);
        $otherTenantOrg = Organization::create(['name' => 'Unrelated Corp', 'status' => 'active']);

        $consAdminRole = Role::where('slug', 'consultancy_admin')->firstOrFail();
        $consRecRole = Role::where('slug', 'consultancy_recruiter')->firstOrFail();
        $clientAdminRole = Role::where('slug', 'client_admin')->firstOrFail();
        $hrRecRole = Role::where('slug', 'hr_recruiter')->firstOrFail();

        $consAdmin = User::create([
            'organization_id' => $consultancyOrg->id,
            'role_id' => $consAdminRole->id,
            'name' => 'Nikhil Consultancy Admin',
            'email' => 'admin@apextalent.test',
            'password' => bcrypt('password'),
            'role' => 'consultancy_admin',
            'status' => 'active',
        ]);

        $consRecruiter = User::create([
            'organization_id' => $consultancyOrg->id,
            'role_id' => $consRecRole->id,
            'name' => 'Sneha Consultancy Recruiter',
            'email' => 'sneha@apextalent.test',
            'password' => bcrypt('password'),
            'role' => 'consultancy_recruiter',
            'status' => 'active',
        ]);

        $outsider = User::create([
            'organization_id' => $otherTenantOrg->id,
            'role_id' => $hrRecRole->id,
            'name' => 'Outsider Recruiter',
            'email' => 'outsider@unrelated.test',
            'password' => bcrypt('password'),
            'role' => 'hr_recruiter',
            'status' => 'active',
        ]);

        // 1. Consultancy Admin creates Consultancy & onboards Client A and Client B
        Sanctum::actingAs($consAdmin);
        $consultancy = $this->postJson('/api/v1/hr/consultancies', [
            'name' => 'Apex Talent Consultancy',
        ])->assertCreated()->json('data');

        $clientA = $this->postJson("/api/v1/hr/consultancies/{$consultancy['id']}/clients", [
            'client_name' => 'Client Alpha FinTech',
            'career_portal_authorized' => true,
        ])->assertCreated()->json('data');

        $clientB = $this->postJson("/api/v1/hr/consultancies/{$consultancy['id']}/clients", [
            'client_name' => 'Client Beta Retail',
        ])->assertCreated()->json('data');

        $clientAOrgId = $clientA['client_organization_id'];
        $clientBOrgId = $clientB['client_organization_id'];

        $jobA = $this->postJson('/api/v1/hr/jobs', [
            'organization_id' => $clientAOrgId,
            'title' => 'FinTech QA Lead',
            'employment_type' => 'full_time',
            'work_mode' => 'hybrid',
            'description' => 'QA Lead for Alpha FinTech.',
        ])->assertCreated()->json('data');

        $jobB = $this->postJson('/api/v1/hr/jobs', [
            'organization_id' => $clientBOrgId,
            'title' => 'Retail Store Manager',
            'employment_type' => 'full_time',
            'work_mode' => 'onsite',
            'description' => 'Store Manager for Beta Retail.',
        ])->assertCreated()->json('data');

        // Assign recruiter ONLY to Client A
        $this->postJson("/api/v1/hr/consultancies/{$consultancy['id']}/assignments", [
            'consultancy_client_id' => $clientA['id'],
            'recruiter_user_id' => $consRecruiter->id,
        ])->assertCreated();

        // 2. Consultancy Recruiter can access Client A, but gets 403 on Client B!
        Sanctum::actingAs($consRecruiter);
        $this->getJson("/api/v1/hr/jobs/{$jobA['id']}")->assertOk();
        $this->getJson("/api/v1/hr/jobs/{$jobB['id']}")->assertForbidden();

        $candA = $this->postJson('/api/v1/hr/candidates', [
            'organization_id' => $clientAOrgId,
            'name' => 'Devika QA',
            'email' => 'devika@qa.test',
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/hr/candidates', [
            'organization_id' => $clientBOrgId,
            'name' => 'Unauthorized Beta Candidate',
            'email' => 'beta@qa.test',
        ])->assertForbidden();

        $appA = $this->postJson('/api/v1/hr/applications', [
            'job_posting_id' => $jobA['id'],
            'candidate_id' => $candA['id'],
            'submitted_to_client' => false,
        ])->assertCreated()->json('data');

        // 3. Client Alpha Admin CANNOT see unsubmitted application, CAN see it once submitted_to_client = true
        $clientAAdmin = User::create([
            'organization_id' => $clientAOrgId,
            'role_id' => $clientAdminRole->id,
            'name' => 'Alpha Client HR',
            'email' => 'client@alpha.test',
            'password' => bcrypt('password'),
            'role' => 'client_admin',
            'status' => 'active',
        ]);

        Sanctum::actingAs($clientAAdmin);
        $this->getJson("/api/v1/hr/applications/{$appA['id']}")->assertForbidden();

        // Consultancy recruiter submits candidate to Client Alpha
        Sanctum::actingAs($consRecruiter);
        $this->postJson("/api/v1/hr/applications/{$appA['id']}/stage", [
            'stage' => 'shortlisted',
            'reason' => 'Shortlisted for Client Alpha review',
            'submitted_to_client' => true,
        ])->assertOk();

        // Now Client Alpha Admin CAN review the submitted application
        Sanctum::actingAs($clientAAdmin);
        $this->getJson("/api/v1/hr/applications/{$appA['id']}")
            ->assertOk()
            ->assertJsonPath('data.submitted_to_client', true);

        // 4. Unrelated tenant recruiter gets 403 on everything
        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/hr/jobs/{$jobA['id']}")->assertForbidden();
        $this->getJson("/api/v1/hr/candidates/{$candA['id']}")->assertForbidden();
        $this->getJson("/api/v1/hr/applications/{$appA['id']}")->assertForbidden();
    }
}
