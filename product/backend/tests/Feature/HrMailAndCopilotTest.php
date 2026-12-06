<?php

namespace Tests\Feature;

use App\Models\HrMailConnection;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrMailAndCopilotTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $hrAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $hrRole = Role::query()->where('slug', 'hr_admin')->firstOrFail();

        $this->org = Organization::query()->create([
            'name' => 'Aprilo Mail Test Corp',
            'email' => 'hr@mailtest.example',
            'status' => 'active',
            'plan' => 'enterprise',
        ]);

        $this->hrAdmin = User::query()->create([
            'organization_id' => $this->org->id,
            'name' => 'Priya HR Admin',
            'email' => 'priya@mailtest.example',
            'password' => bcrypt('Secret#2026'),
            'role' => 'hr_admin',
            'role_id' => $hrRole->id,
            'status' => 'active',
        ]);
    }

    public function test_secured_hr_mail_encryption_read_approval_gate_triage_and_today_summary(): void
    {
        Sanctum::actingAs($this->hrAdmin);

        // 1. Configure HR Mailbox with App Password -> must be encrypted at rest and NEVER returned in JSON
        $cfgRes = $this->postJson('/api/v1/hr/mail/configure', [
            'provider' => 'gmail_imap',
            'email_address' => 'hr@mailtest.example',
            'password' => 'super-secret-app-password-1234',
        ])->assertOk();

        $cfgRes->assertJsonPath('data.has_credentials', true);
        $cfgRes->assertJsonPath('data.is_read_approved', false);
        $this->assertArrayNotHasKey('password_encrypted', $cfgRes->json('data'));

        $conn = HrMailConnection::query()->where('organization_id', $this->org->id)->firstOrFail();
        $this->assertNotSame('super-secret-app-password-1234', $conn->password_encrypted);
        $this->assertSame('super-secret-app-password-1234', $conn->getDecryptedPassword());

        // 2. HR Read-Approval Gate: inbound webhook or sync BEFORE HR approval must be blocked (422)
        $this->postJson("/api/v1/hr/mail/inbound/{$conn->webhook_secret}", [
            'from_email' => 'candidate@example.com',
            'subject' => 'Applying for Senior Java Developer position',
            'body_text' => 'Attached my resume with 6 years of Java and Spring Boot experience.',
        ])->assertStatus(422);

        // 3. Grant explicit HR Read Approval
        $this->postJson('/api/v1/hr/mail/approve-read')
            ->assertOk()
            ->assertJsonPath('data.is_read_approved', true);

        // 4. Ingest real emails via signed webhook and verify automatic HR categorization
        $this->postJson("/api/v1/hr/mail/inbound/{$conn->webhook_secret}", [
            'from_email' => 'arjun.java@example.com',
            'from_name' => 'Arjun Kumar',
            'subject' => 'Application for Java Developer - 5 yrs experience',
            'body_text' => 'Please find attached my resume and CV for the Java Spring Boot position.',
        ])->assertCreated()->assertJsonPath('data.category', 'job_application');

        $this->postJson("/api/v1/hr/mail/inbound/{$conn->webhook_secret}", [
            'from_email' => 'sneha.emp@mailtest.example',
            'from_name' => 'Sneha Rao',
            'subject' => 'Urgent Sick Leave Request for Tomorrow',
            'body_text' => 'Hi HR, requesting medical sick leave for tomorrow due to fever.',
        ])->assertCreated()
            ->assertJsonPath('data.category', 'leave_request')
            ->assertJsonPath('data.priority', 'urgent');

        $this->postJson("/api/v1/hr/mail/inbound/{$conn->webhook_secret}", [
            'from_email' => 'newjoiner@example.com',
            'subject' => 'PAN card and Aadhaar KYC documents for onboarding',
            'body_text' => 'Sharing my Aadhaar and PAN for background verification.',
        ])->assertCreated()->assertJsonPath('data.category', 'onboarding_kyc');

        // 5. Verify Today's Mail Summary counts
        $inboxRes = $this->getJson('/api/v1/hr/mail?range=today')->assertOk();
        $inboxRes->assertJsonPath('summary.today_total', 3);
        $inboxRes->assertJsonPath('summary.urgent_today', 1);

        $breakdown = collect($inboxRes->json('summary.breakdown'))->keyBy('category');
        $this->assertSame(1, $breakdown['job_application']['today_count']);
        $this->assertSame(1, $breakdown['leave_request']['today_count']);
        $this->assertSame(1, $breakdown['onboarding_kyc']['today_count']);

        // 6. Live Database-Backed Co-Pilot queries today's real HR mails AND executes requirement creation
        $mailCopilot = $this->postJson('/api/v1/hr/copilot', [
            'prompt' => "Give me today's HR mail summary",
        ])->assertOk();
        $mailCopilot->assertJsonPath('data.intent', 'mail_summary');
        $this->assertStringContainsString('Total emails received today: 3', $mailCopilot->json('data.answer'));

        $actionCopilot = $this->postJson('/api/v1/hr/copilot', [
            'prompt' => 'Create hiring requirement: I need 3 Java developers in Hyderabad with Spring Boot',
        ])->assertOk();
        $actionCopilot->assertJsonPath('data.intent', 'create_requirement');
        $actionCopilot->assertJsonPath('data.action_taken.type', 'requirement_created');
        $this->assertDatabaseHas('hr_hiring_requirements', [
            'organization_id' => $this->org->id,
            'headcount' => 3,
            'location' => 'Hyderabad',
        ]);

        // 7. Promote candidate email directly from HR Mail Inbox into Candidate Pipeline & save AI Fit Category
        $job = \App\Models\HrJobPosting::query()->create([
            'organization_id' => $this->org->id,
            'title' => 'Senior Java Developer',
            'slug' => 'senior-java-developer',
            'location' => 'Hyderabad',
            'employment_type' => 'full_time',
            'openings_count' => 3,
            'status' => 'open',
            'required_skills' => ['Java', 'Spring Boot', 'Microservices'],
            'description' => 'Java Spring Boot Microservices engineer',
            'created_by' => $this->hrAdmin->id,
        ]);

        $jobMailId = collect($inboxRes->json('data'))->firstWhere('category', 'job_application')['id'];
        $promoteRes = $this->postJson("/api/v1/hr/mail/messages/{$jobMailId}/promote-candidate", [
            'job_posting_id' => $job->id,
        ])->assertCreated();

        $this->assertNotNull($promoteRes->json('data.ai_fit_category'));
        $this->assertDatabaseHas('hr_candidates', [
            'organization_id' => $this->org->id,
            'email' => 'arjun.java@example.com',
            'source' => 'hr_mail',
            'ai_fit_category' => $promoteRes->json('data.ai_fit_category'),
        ]);
    }
}
