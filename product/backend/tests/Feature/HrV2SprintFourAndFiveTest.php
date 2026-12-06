<?php

namespace Tests\Feature;

use App\Models\HrApplication;
use App\Models\HrJobPosting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ApriloInfotechHrDemoSeeder;
use Database\Seeders\ProductsAndPlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrV2SprintFourAndFiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductsAndPlansSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApriloInfotechHrDemoSeeder::class);
    }

    public function test_public_career_portal_apply_track_interview_scorecard_and_offer_approval_acceptance(): void
    {
        Storage::fake('local');

        $hrAdmin = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        $manager = User::where('email', 'manager@apriloinfotech.com')->firstOrFail();
        $recruiterRole = Role::where('slug', 'hr_recruiter')->firstOrFail();
        $recruiter = User::create([
            'organization_id' => $hrAdmin->organization_id,
            'role_id' => $recruiterRole->id,
            'name' => 'Tanvi Recruiter',
            'email' => 'tanvi.recruiter@apriloinfotech.com',
            'password' => bcrypt('password'),
            'role' => 'hr_recruiter',
            'status' => 'active',
        ]);

        // Publish one job, leave another as draft
        $publishedJob = HrJobPosting::where('organization_id', $hrAdmin->organization_id)
            ->where('slug', 'senior-laravel-vue-engineer')
            ->firstOrFail();
        $publishedJob->update(['status' => 'published', 'published_at' => now()]);

        $draftJob = HrJobPosting::where('organization_id', $hrAdmin->organization_id)
            ->where('slug', 'hr-operations-executive')
            ->firstOrFail();
        $draftJob->update(['status' => 'draft']);

        // 1. Public Career Portal exposes ONLY published vacancies
        $portal = $this->getJson('/api/v1/hr/public/careers/aprilo-infotech')
            ->assertOk()
            ->json('data');

        $this->assertEquals('Aprilo Infotech', $portal['organization']['name']);
        $this->assertCount(1, $portal['vacancies']);
        $this->assertEquals($publishedJob->id, $portal['vacancies'][0]['id']);

        // 2. External candidate applies with consent & private resume
        $apply = $this->postJson("/api/v1/hr/public/careers/aprilo-infotech/jobs/{$publishedJob->id}/apply", [
            'name' => 'Raghav Menon',
            'email' => 'raghav.menon@example.com',
            'phone' => '+91-9899001122',
            'experience_years' => 4,
            'notice_period_days' => 30,
            'consent_given' => true,
            'resume' => UploadedFile::fake()->createWithContent('raghav.txt', '4 years in Laravel, Vue.js, MySQL, Redis.'),
        ])->assertCreated()->json('data');

        $trackingToken = $apply['tracking_token'];
        $applicationId = $apply['application_id'];

        // Candidate tracks application safely (no internal AI score or notes leaked)
        $track = $this->getJson("/api/v1/hr/public/applications/track/{$trackingToken}")
            ->assertOk()
            ->json('data');
        $this->assertEquals('applied', $track['stage']);
        $this->assertArrayNotHasKey('ai_match_score', $track);

        // 3. Recruiter schedules timezone-aware interview & Engineering Manager submits scorecard
        Sanctum::actingAs($recruiter);
        $interview = $this->postJson('/api/v1/hr/interviews', [
            'application_id' => $applicationId,
            'round_name' => 'Technical Architecture Round',
            'mode' => 'video',
            'meeting_link' => 'https://meet.google.com/apr-hr-test',
            'scheduled_at' => '2026-12-15 11:00:00',
            'duration_minutes' => 60,
            'timezone' => 'Asia/Kolkata',
            'interviewer_ids' => [$manager->id],
        ])->assertCreated()->json('data');

        $this->assertEquals('interview_scheduled', HrApplication::findOrFail($applicationId)->stage);

        Sanctum::actingAs($manager);
        $this->postJson("/api/v1/hr/interviews/{$interview['id']}/feedback", [
            'overall_rating' => 5,
            'scorecard_json' => ['technical' => 5, 'communication' => 4, 'system_design' => 5],
            'recommendation' => 'strong_yes',
            'strengths' => 'Deep Laravel and multi-tenant architecture expertise.',
        ])->assertCreated();

        // 4. Offer Management: Draft -> Cannot send unapproved (422) -> Recruiter cannot approve (403) -> HR Admin approves -> Send -> Candidate accepts
        Sanctum::actingAs($recruiter);
        $offer = $this->postJson('/api/v1/hr/offers', [
            'application_id' => $applicationId,
            'designation' => 'Senior Laravel & Vue.js Engineer',
            'compensation_json' => ['base_salary' => 1400000, 'variable_bonus' => 150000, 'total_ctc' => 1550000],
            'currency' => 'INR',
            'joining_date' => '2027-01-10',
            'reporting_manager_id' => $manager->id,
        ])->assertCreated()->json('data');

        // Unapproved offer CANNOT be sent!
        $this->postJson("/api/v1/hr/offers/{$offer['id']}/send")->assertStatus(422);

        $this->postJson("/api/v1/hr/offers/{$offer['id']}/submit-approval")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        // Recruiter lacks hr.offers.approve -> 403
        $this->postJson("/api/v1/hr/offers/{$offer['id']}/approve", ['decision' => 'approved'])->assertForbidden();

        // HR Admin approves offer
        Sanctum::actingAs($hrAdmin);
        $this->postJson("/api/v1/hr/offers/{$offer['id']}/approve", [
            'decision' => 'approved',
            'comments' => 'Within approved band for Senior Engineer.',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        // Now offer can be sent -> generates secure acceptance_token
        $sent = $this->postJson("/api/v1/hr/offers/{$offer['id']}/send")
            ->assertOk()
            ->json('data');
        $this->assertEquals('sent', $sent['status']);
        $acceptanceToken = $sent['acceptance_token'];

        // 5. External candidate views & accepts offer via tokenized link
        $this->getJson("/api/v1/hr/public/offers/{$acceptanceToken}")
            ->assertOk()
            ->assertJsonPath('data.designation', 'Senior Laravel & Vue.js Engineer');

        $this->postJson("/api/v1/hr/public/offers/{$acceptanceToken}/respond", [
            'decision' => 'accept',
            'notes' => 'Excited to join Aprilo Infotech!',
        ])->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->assertEquals('offer_accepted', HrApplication::findOrFail($applicationId)->stage);

        // 6. Unrelated tenant gets 403 on interview & offer
        $otherOrg = Organization::create(['name' => 'Rival Corp', 'status' => 'active']);
        $otherHr = User::create([
            'organization_id' => $otherOrg->id,
            'role_id' => Role::where('slug', 'hr_admin')->firstOrFail()->id,
            'name' => 'Rival HR',
            'email' => 'rival@corp.test',
            'password' => bcrypt('password'),
            'role' => 'hr_admin',
            'status' => 'active',
        ]);
        Sanctum::actingAs($otherHr);
        $this->getJson("/api/v1/hr/offers/{$offer['id']}")->assertForbidden();
        $this->putJson("/api/v1/hr/interviews/{$interview['id']}", ['status' => 'cancelled'])->assertForbidden();
    }
}
