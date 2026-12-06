<?php

namespace Tests\Feature;

use App\Models\HrCandidate;
use App\Models\HrChecklist;
use App\Models\HrEmployeeVerification;
use App\Models\HrOnboardingPipelineLog;
use App\Models\User;
use App\Services\Hr\HrAutomationService;
use Database\Seeders\ApriloInfotechHrDemoSeeder;
use Database\Seeders\ProductsAndPlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrV2SprintThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductsAndPlansSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApriloInfotechHrDemoSeeder::class);
    }

    public function test_onboarding_checklist_enforces_real_ekyc_gates_and_records_pipeline_blocker_logs(): void
    {
        Storage::fake('local');

        $hrAdmin = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        $employee = User::where('email', 'priya.dev@apriloinfotech.com')->firstOrFail();

        $checklist = app(HrAutomationService::class)->startChecklist(
            $hrAdmin->organization,
            $employee,
            'onboarding',
            $hrAdmin
        );

        $panStep = $checklist->items->firstWhere('verification_rule', 'kyc_pan_verified');
        $aadhaarStep = $checklist->items->firstWhere('verification_rule', 'kyc_aadhaar_verified');
        $itStep = $checklist->items->firstWhere('verification_rule', 'human_evidence_required');

        Sanctum::actingAs($hrAdmin);

        // 1. Attempting to check off PAN step without verification MUST FAIL (422) and log gate_blocked
        $this->postJson("/api/v1/hr/onboarding/items/{$panStep->id}/verify")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['verification_gate']);

        $this->assertTrue(
            HrOnboardingPipelineLog::where('checklist_id', $checklist->id)
                ->where('event_type', 'gate_blocked')
                ->exists()
        );

        // 2. Invalid PAN format MUST FAIL (422)
        $this->postJson("/api/v1/hr/onboarding/{$checklist->id}/kyc", [
            'verification_type' => 'pan',
            'document_number' => 'BADPAN123',
        ])->assertStatus(422);

        // 3. Valid PAN submission stores masked value (never plaintext) as pending_review
        $panVerif = $this->postJson("/api/v1/hr/onboarding/{$checklist->id}/kyc", [
            'verification_type' => 'pan',
            'document_number' => 'ABCDE1234F',
            'document_file' => UploadedFile::fake()->create('pan.pdf', 120, 'application/pdf'),
        ])->assertCreated()->json('data');

        $this->assertEquals('ABXXXXX34F', $panVerif['document_number_masked']);
        $this->assertEquals('pending_review', $panVerif['status']);

        // Still blocked until human HR reviewer verifies it!
        $this->postJson("/api/v1/hr/onboarding/items/{$panStep->id}/verify")->assertStatus(422);

        // 4. Human HR reviewer verifies PAN with feedback -> now PAN step PASSES
        $this->postJson("/api/v1/hr/verifications/{$panVerif['id']}/review", [
            'decision' => 'verified',
            'feedback_notes' => 'PAN matched against physical copy and name.',
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        $report = $this->postJson("/api/v1/hr/onboarding/items/{$panStep->id}/verify")
            ->assertOk()
            ->json('data');

        // Pipeline report clearly shows where onboarding is stopped next (Aadhaar eKYC) and full logs
        $this->assertEquals($aadhaarStep->title, $report['checklist']['current_stopped_at']);
        $this->assertNotEmpty($report['blockers']);
        $this->assertNotEmpty($report['pipeline_logs']);

        // 5. Evidence-required step cannot be blindly checked without real notes
        $this->postJson("/api/v1/hr/onboarding/items/{$itStep->id}/verify", [
            'evidence_notes' => '',
        ])->assertStatus(422);

        $this->postJson("/api/v1/hr/onboarding/items/{$itStep->id}/verify", [
            'evidence_notes' => 'Created priya.dev@apriloinfotech.com and added to GitHub org.',
        ])->assertOk();
    }

    public function test_ai_jd_generator_private_resume_upload_recruiter_correction_and_usage_metering(): void
    {
        Storage::fake('local');

        $hrAdmin = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        Sanctum::actingAs($hrAdmin);

        // 1. AI JD Generator
        $jd = $this->postJson('/api/v1/hr/jobs/generate-jd', [
            'title' => 'AI Backend Engineer',
            'department' => 'Engineering',
            'experience_range' => '3-5 years',
            'skills_required' => ['Laravel', 'Python', 'Redis'],
        ])->assertOk()->json('data');

        $this->assertTrue($jd['requires_recruiter_approval']);
        $this->assertNotEmpty($jd['screening_questions']);

        // 2. Private Resume Upload + Structured Extraction
        $candidate = HrCandidate::where('organization_id', $hrAdmin->organization_id)->firstOrFail();
        $resumeFile = UploadedFile::fake()->createWithContent(
            'siddharth_resume.txt',
            "Siddharth Rao\nEmail: siddharth.rao@example.com\nPhone: +91 9810011223\nB.Tech Computer Science\n5 years experience in Laravel, Vue.js, MySQL, Redis, Docker.\nNotice Period: 30 days"
        );

        $upload = $this->postJson("/api/v1/hr/candidates/{$candidate->id}/resume", [
            'resume' => $resumeFile,
        ])->assertCreated()->json('data');

        $this->assertEquals('parsed', $upload['document']['parse_status']);
        $this->assertStringStartsWith('private/hr/resumes/', $upload['document']['storage_path']);
        $this->assertContains('Laravel', $upload['candidate']['skills']);
        $this->assertEquals(30, $upload['candidate']['notice_period_days']);

        // 3. Recruiter reviews & corrects extracted profile
        $corrected = $this->patchJson("/api/v1/hr/candidates/{$candidate->id}/parsed-profile", [
            'experience_years' => 5.5,
            'notice_period_days' => 15,
            'location' => 'Pune, India',
        ])->assertOk()->json('data');

        $this->assertEquals(5.5, (float) $corrected['experience_years']);
        $this->assertFalse($corrected['parsed_profile']['requires_human_review']);

        // 4. Per-Tenant AI Usage Metering
        $usage = $this->getJson('/api/v1/hr/ai/usage')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(2, $usage['total_calls']);
        $this->assertGreaterThan(0, $usage['total_tokens_estimated']);
    }
}
