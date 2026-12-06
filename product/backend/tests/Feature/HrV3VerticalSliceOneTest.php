<?php

namespace Tests\Feature;

use App\Models\HrCandidate;
use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrV3VerticalSliceOneTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private User $hrAdminA;
    private Organization $orgB;
    private User $hrAdminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $hrRole = Role::query()->where('slug', 'hr_admin')->firstOrFail();

        $this->orgA = Organization::query()->create([
            'name' => 'NovaTech Test Tenant',
            'email' => 'hr@novatech-test.example',
            'status' => 'active',
            'plan' => 'enterprise',
        ]);

        $this->hrAdminA = User::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Meera HR Lead',
            'email' => 'meera@novatech-test.example',
            'password' => bcrypt('Secret#2026'),
            'role' => 'hr_admin',
            'role_id' => $hrRole->id,
            'status' => 'active',
        ]);

        $this->orgB = Organization::query()->create([
            'name' => 'Other Customer Org',
            'email' => 'hr@other-org.example',
            'status' => 'active',
            'plan' => 'pro',
        ]);

        $this->hrAdminB = User::query()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Other HR Lead',
            'email' => 'other@other-org.example',
            'password' => bcrypt('Secret#2026'),
            'role' => 'hr_admin',
            'role_id' => $hrRole->id,
            'status' => 'active',
        ]);
    }

    public function test_end_to_end_four_java_developers_autonomous_recruitment_vertical_slice(): void
    {
        Sanctum::actingAs($this->hrAdminA);

        // Seed 1 real internal candidate in tenant A to verify InternalCandidatePoolConnector
        HrCandidate::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Sandeep Reddy (Internal Pool)',
            'email' => 'sandeep.internal@novatech-test.example',
            'phone' => '+91-9848099999',
            'current_title' => 'Senior Java Engineer',
            'current_company' => 'Hyderabad Systems',
            'location' => 'Hyderabad',
            'total_experience_years' => 5.5,
            'skills' => ['Java', 'Spring Boot', 'Microservices', 'AWS'],
            'source' => 'referral',
        ]);

        $prompt = 'I need four Java developers with 4-7 years of experience in Hyderabad, with Spring Boot and Microservices.';

        // 1. Conversational Requirement Analysis
        $analyzeRes = $this->postJson('/api/v1/hr/requirements/analyze', [
            'prompt' => $prompt,
        ])->assertOk();

        $analyzeRes->assertJsonPath('data.extracted.headcount', 4);
        $analyzeRes->assertJsonPath('data.extracted.min_experience_years', 4);
        $analyzeRes->assertJsonPath('data.extracted.max_experience_years', 7);
        $analyzeRes->assertJsonPath('data.extracted.location', 'Hyderabad');
        $analyzeRes->assertJsonPath('data.agent_execution.agent_key', 'requirement_analyst');

        // 2. Persist Hiring Requirement
        $createRes = $this->postJson('/api/v1/hr/requirements', [
            'raw_prompt' => $prompt,
        ])->assertCreated();

        $reqId = $createRes->json('data.id');
        $createRes->assertJsonPath('data.requirement_code', 'HR-REQ-1001');
        $createRes->assertJsonPath('data.status', HrHiringRequirement::STATUS_CLARIFICATION);
        $createRes->assertJsonPath('data.headcount', 4);

        // 3. Edit Skills & Weights
        $this->putJson("/api/v1/hr/requirements/{$reqId}/skills", [
            'skills' => [
                ['skill_name' => 'Java', 'category' => 'mandatory', 'weight' => 30, 'min_years' => 4, 'synonyms' => ['Core Java', 'Java 17']],
                ['skill_name' => 'Spring Boot', 'category' => 'mandatory', 'weight' => 25, 'min_years' => 3, 'synonyms' => ['SpringBoot', 'Spring Cloud']],
                ['skill_name' => 'Microservices', 'category' => 'mandatory', 'weight' => 25, 'min_years' => 2, 'synonyms' => ['Distributed Systems']],
                ['skill_name' => 'Kafka', 'category' => 'preferred', 'weight' => 10, 'synonyms' => ['Apache Kafka']],
                ['skill_name' => 'AWS', 'category' => 'preferred', 'weight' => 10, 'synonyms' => ['Amazon Web Services']],
            ],
        ])->assertOk();

        // 4. Inspect Sources — External connectors must honestly report not_configured
        $sourcesRes = $this->getJson('/api/v1/hr/sources')->assertOk();
        $sources = collect($sourcesRes->json('data'));

        $demoSource = $sources->firstWhere('provider_key', 'demo_talent_pool');
        $internalSource = $sources->firstWhere('provider_key', 'internal_pool');
        $linkedinSource = $sources->firstWhere('provider_key', 'linkedin_recruiter');

        $this->assertNotNull($demoSource);
        $this->assertTrue($demoSource['is_demo']);
        $this->assertSame('active', $demoSource['status']);
        $this->assertFalse($internalSource['is_demo']);
        $this->assertSame('not_configured', $linkedinSource['status']);

        // Testing unconfigured LinkedIn connector must honestly fail (no fake success)
        $this->postJson("/api/v1/hr/sources/{$linkedinSource['id']}/test")
            ->assertOk()
            ->assertJsonPath('data.ok', false)
            ->assertJsonPath('data.status', HrSourceConnection::STATUS_NOT_CONFIGURED);

        // 5. Mandatory HR Approval Gate: sourcing BEFORE approval must be blocked with 422
        $this->postJson("/api/v1/hr/requirements/{$reqId}/source", [
            'source_connection_ids' => [$demoSource['id']],
        ])->assertStatus(422);

        // 6. Submit Clarifications & Approve Requirement
        $this->postJson("/api/v1/hr/requirements/{$reqId}/clarify", [
            'answers' => [
                'budget_range' => '18–26 LPA',
                'notice_period' => 'Up to 30 days',
            ],
            'notice_period_preference' => 'Up to 30 days',
        ])->assertOk()->assertJsonPath('data.status', HrHiringRequirement::STATUS_AWAITING_APPROVAL);

        $this->postJson("/api/v1/hr/requirements/{$reqId}/approve", [
            'approval_notes' => 'Approved by Engineering & HR Lead.',
        ])->assertOk()->assertJsonPath('data.status', HrHiringRequirement::STATUS_READY_TO_SOURCE);

        // 7. Execute Sourcing across Internal Pool + Clearly Labelled Demo Connector
        $sourcingRes = $this->postJson("/api/v1/hr/requirements/{$reqId}/source", [
            'source_connection_ids' => [$internalSource['id'], $demoSource['id']],
        ])->assertCreated();

        $sourcingRes->assertJsonPath('requirement.status', HrHiringRequirement::STATUS_CANDIDATE_REVIEW);
        $this->assertGreaterThanOrEqual(1, $sourcingRes->json('data.duplicates_merged'));
        $this->assertGreaterThanOrEqual(4, $sourcingRes->json('data.high_match_count'));

        // Verify explainable scoring & missing-field neutrality (Arjun Varma has missing notice_period & expected_ctc)
        $results = collect($sourcingRes->json('data.results'));
        $arjun = $results->firstWhere('candidate_name', 'Arjun Varma');
        $this->assertNotNull($arjun);
        $this->assertContains('notice_period', $arjun['missing_fields']);
        $this->assertContains('expected_ctc', $arjun['missing_fields']);
        $this->assertGreaterThanOrEqual(80, $arjun['match_score'], 'Missing fields must not penalize candidate score');

        // Verify intentional duplicate was flagged
        $dup = $results->firstWhere('is_duplicate', true);
        $this->assertNotNull($dup);

        // 8. Persist HR Candidate Selection
        $topCandidate = $results->where('is_duplicate', false)->sortByDesc('match_score')->first();
        $this->postJson("/api/v1/hr/requirements/{$reqId}/selections", [
            'result_id' => $topCandidate['id'],
            'hr_selection_status' => 'selected',
            'hr_notes' => 'Strong Spring Boot & Microservices match in Hyderabad.',
        ])->assertOk()
            ->assertJsonPath('data.hr_selection_status', 'selected');

        // 9. Verify Live Workflow & AI Agent Activity Timeline
        $timelineRes = $this->getJson("/api/v1/hr/requirements/{$reqId}/workflow")->assertOk();
        $agentKeys = collect($timelineRes->json('data.activity_timeline'))->pluck('agent_key')->all();
        $this->assertContains('requirement_analyst', $agentKeys);
        $this->assertContains('governance_gate', $agentKeys);
        $this->assertContains('sourcing_orchestrator', $agentKeys);
        $this->assertContains('explainable_matcher', $agentKeys);
        $this->assertContains('hr_reviewer', $agentKeys);
    }

    public function test_cross_tenant_isolation_blocks_other_organization_from_accessing_requirements(): void
    {
        Sanctum::actingAs($this->hrAdminA);

        $reqId = $this->postJson('/api/v1/hr/requirements', [
            'raw_prompt' => 'Need 2 Java developers in Hyderabad with Spring Boot.',
        ])->assertCreated()->json('data.id');

        $sourceId = $this->getJson('/api/v1/hr/sources')->assertOk()->json('data.0.id');

        // Switch to Tenant B
        Sanctum::actingAs($this->hrAdminB);

        $this->getJson("/api/v1/hr/requirements/{$reqId}")->assertForbidden();
        $this->postJson("/api/v1/hr/requirements/{$reqId}/approve")->assertForbidden();
        $this->postJson("/api/v1/hr/sources/{$sourceId}/test")->assertForbidden();
    }

    public function test_workflow_studio_multiple_pipelines_and_big_data_employee_directory(): void
    {
        Sanctum::actingAs($this->hrAdminA);

        // 1. Starter workflows are paginated & summarized
        $listRes = $this->getJson('/api/v1/hr/workflows-studio?per_page=10')->assertOk();
        $this->assertGreaterThanOrEqual(3, $listRes->json('summary.total'));
        $this->assertSame(1, $listRes->json('meta.current_page'));

        // 2. HR creates a custom multi-step hiring pipeline
        $customWf = $this->postJson('/api/v1/hr/workflows-studio', [
            'name' => 'Java Architects 5-Step Pipeline',
            'category' => 'recruitment',
            'description' => 'Custom workflow for principal Java hiring.',
            'is_active' => true,
            'steps_json' => [
                ['title' => 'AI Requirement Extraction', 'step_type' => 'ai_extract', 'owner_type' => 'ai_agent', 'requires_approval' => false],
                ['title' => 'VP Engineering Approval', 'step_type' => 'hr_approval', 'owner_type' => 'hiring_manager', 'requires_approval' => true],
                ['title' => 'Connector Sourcing', 'step_type' => 'source_connectors', 'owner_type' => 'ai_agent', 'requires_approval' => false],
                ['title' => 'Architecture Round', 'step_type' => 'interview_round', 'owner_type' => 'hiring_manager', 'requires_approval' => false],
                ['title' => 'Offer Release', 'step_type' => 'offer_approval', 'owner_type' => 'hr_admin', 'requires_approval' => true],
            ],
        ])->assertCreated();

        $wfId = $customWf->json('data.id');
        $this->assertCount(5, $customWf->json('data.steps_json'));

        // 3. Attach custom workflow when creating a Hiring Requirement
        $reqRes = $this->postJson('/api/v1/hr/requirements', [
            'raw_prompt' => 'Need 2 Java architects in Hyderabad with Spring Boot and Microservices.',
            'workflow_definition_id' => $wfId,
        ])->assertCreated();

        $reqRes->assertJsonPath('data.workflow_definition_id', $wfId);
        $this->assertCount(5, $reqRes->json('data.workflow_steps_snapshot'));

        // 4. Big-data Employee Directory supports server-side pagination + SQL aggregations
        $dirRes = $this->getJson('/api/v1/hr/employees-directory?per_page=20&page=1')->assertOk();
        $dirRes->assertJsonStructure([
            'data',
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            'analytics' => ['total', 'active', 'by_department', 'by_work_mode', 'by_status'],
        ]);
    }
}
