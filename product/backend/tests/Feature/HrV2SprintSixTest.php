<?php

namespace Tests\Feature;

use App\Models\HrAutomationTask;
use App\Models\User;
use Database\Seeders\ApriloInfotechHrDemoSeeder;
use Database\Seeders\ProductsAndPlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrV2SprintSixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductsAndPlansSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApriloInfotechHrDemoSeeder::class);
    }

    public function test_idempotent_workflow_execution_condition_filtering_and_recruitment_analytics(): void
    {
        $hrAdmin = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        Sanctum::actingAs($hrAdmin);

        // 1. Create & activate workflow
        $wf = $this->postJson('/api/v1/hr/workflows', [
            'name' => 'Hybrid Candidate Triage Task',
            'trigger_event' => 'candidate_applied',
            'conditions_json' => ['work_mode' => 'hybrid'],
            'actions_json' => [
                [
                    'type' => 'create_task',
                    'title' => 'Review hybrid applicant {{candidate_name}}',
                    'description' => 'Review resume & schedule screening call.',
                    'sla_hours' => 12,
                ],
                [
                    'type' => 'log_notification',
                    'channel' => 'whatsapp',
                    'message' => 'New hybrid application received for {{candidate_name}}.',
                ],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/hr/workflows/{$wf['id']}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        // 2. Dispatch event -> creates 1 execution, 2 steps, 1 task
        $exec1 = $this->postJson('/api/v1/hr/workflows/trigger', [
            'trigger_event' => 'candidate_applied',
            'idempotency_key' => 'app-evt-1001',
            'context' => ['work_mode' => 'hybrid', 'candidate_name' => 'Aarav Rao'],
        ])->assertOk()->json('data');

        $this->assertCount(1, $exec1);
        $this->assertEquals('completed', $exec1[0]['status']);
        $this->assertCount(2, $exec1[0]['steps']);
        $this->assertEquals(1, HrAutomationTask::where('organization_id', $hrAdmin->organization_id)->count());

        // 3. Re-dispatch with SAME idempotency_key -> idempotent (no duplicate task!)
        $exec2 = $this->postJson('/api/v1/hr/workflows/trigger', [
            'trigger_event' => 'candidate_applied',
            'idempotency_key' => 'app-evt-1001',
            'context' => ['work_mode' => 'hybrid', 'candidate_name' => 'Aarav Rao'],
        ])->assertOk()->json('data');

        $this->assertEquals($exec1[0]['id'], $exec2[0]['id']);
        $this->assertEquals(1, HrAutomationTask::where('organization_id', $hrAdmin->organization_id)->count());

        // 4. Non-matching condition -> skipped execution
        $skipped = $this->postJson('/api/v1/hr/workflows/trigger', [
            'trigger_event' => 'candidate_applied',
            'idempotency_key' => 'app-evt-1002',
            'context' => ['work_mode' => 'onsite', 'candidate_name' => 'Onsite Candidate'],
        ])->assertOk()->json('data');

        $this->assertEquals('skipped', $skipped[0]['status']);

        // 5. Recruitment & Consultancy Analytics API
        $analytics = $this->getJson('/api/v1/hr/analytics/recruitment')
            ->assertOk()
            ->json('data');

        $this->assertArrayHasKey('active_vacancies', $analytics);
        $this->assertArrayHasKey('total_applications', $analytics);
        $this->assertArrayHasKey('stage_funnel', $analytics);
        $this->assertArrayHasKey('offer_acceptance_rate_percent', $analytics);
    }
}
