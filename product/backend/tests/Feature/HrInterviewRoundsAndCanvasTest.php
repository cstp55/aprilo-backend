<?php

namespace Tests\Feature;

use App\Models\HrApplication;
use App\Models\HrCandidate;
use App\Models\HrInterview;
use App\Models\HrJobPosting;
use App\Models\HrWorkflowCandidateState;
use App\Models\HrWorkflowDefinition;
use App\Models\HrWorkflowExecution;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ApriloInfotechHrDemoSeeder;
use Database\Seeders\ProductsAndPlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HrInterviewRoundsAndCanvasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductsAndPlansSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApriloInfotechHrDemoSeeder::class);
    }

    public function test_hr_can_schedule_interview_with_round_type_and_in_house_interviewers_and_rejects_cross_tenant_interviewer(): void
    {
        $hrUser = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        $orgId = $hrUser->organization_id;

        $inHouseEmployees = User::where('organization_id', $orgId)
            ->where('id', '!=', $hrUser->id)
            ->orderBy('name')
            ->take(2)
            ->get();
        $this->assertCount(2, $inHouseEmployees);
        [$leadEmp, $panelEmp] = [$inHouseEmployees[0], $inHouseEmployees[1]];

        $job = HrJobPosting::where('organization_id', $orgId)->firstOrFail();
        $candidate = HrCandidate::create([
            'organization_id' => $orgId,
            'job_posting_id' => $job->id,
            'name' => 'Aarav Sharma',
            'email' => 'aarav.' . Str::random(5) . '@candidate.test',
            'phone' => '+919876543210',
            'stage' => 'shortlisted',
        ]);
        $application = HrApplication::create([
            'organization_id' => $orgId,
            'job_posting_id' => $job->id,
            'candidate_id' => $candidate->id,
            'stage' => 'shortlisted',
            'source' => 'career_page',
            'applied_at' => now(),
        ]);

        $res = $this->actingAs($hrUser)->postJson('/admin/hr/api/interviews', [
            'application_id' => $application->id,
            'round_type' => 'managerial_round',
            'round_name' => 'Managerial Architecture Round',
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'meeting_link' => 'https://meet.google.com/aprilo-mgr',
            'duration_minutes' => 60,
            'interviewer_ids' => [$leadEmp->id, $panelEmp->id],
        ]);

        $res->assertCreated()->assertJsonPath('ok', true);

        $interview = HrInterview::with('interviewers')->findOrFail($res->json('id'));
        $this->assertSame('managerial_round', $interview->round_type);
        $this->assertCount(2, $interview->interviewers);
        $this->assertSame('lead', $interview->interviewers->firstWhere('user_id', $leadEmp->id)?->role);
        $this->assertSame('panel', $interview->interviewers->firstWhere('user_id', $panelEmp->id)?->role);

        // Bootstrap exposes round_type_label and rich interviewer_details
        $boot = $this->actingAs($hrUser)->getJson('/admin/hr/api/bootstrap')->assertOk();
        $found = collect($boot->json('interviews'))->firstWhere('id', $interview->id);
        $this->assertNotNull($found);
        $this->assertSame('managerial_round', $found['round_type']);
        $this->assertSame('Managerial-Round', $found['round_type_label']);
        $this->assertCount(2, $found['interviewer_details']);

        // Cross-tenant interviewer isolation check
        $otherOrg = Organization::create([
            'name' => 'Other Org',
            'slug' => 'other-org-' . Str::random(6),
            'status' => 'active',
        ]);
        $empRole = Role::where('slug', 'employee')->firstOrFail();
        $outsider = User::create([
            'organization_id' => $otherOrg->id,
            'name' => 'Outsider User',
            'email' => 'outsider.' . Str::random(5) . '@other.test',
            'password' => bcrypt('password'),
            'role_id' => $empRole->id,
            'role_slug' => 'employee',
            'status' => 'active',
        ]);

        $this->actingAs($hrUser)->postJson('/admin/hr/api/interviews', [
            'application_id' => $application->id,
            'round_type' => 'f2f_round',
            'round_name' => 'F2F Round',
            'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'interviewer_ids' => [$outsider->id],
        ])->assertStatus(422);
    }

    public function test_workflow_canvas_supports_interview_round_types_and_in_house_interviewers(): void
    {
        $hrUser = User::where('email', 'hr@apriloinfotech.com')->firstOrFail();
        $orgId = $hrUser->organization_id;

        $inHouseEmployees = User::where('organization_id', $orgId)
            ->where('id', '!=', $hrUser->id)
            ->orderBy('name')
            ->take(2)
            ->get();
        [$leadEmp, $panelEmp] = [$inHouseEmployees[0], $inHouseEmployees[1]];

        $job = HrJobPosting::where('organization_id', $orgId)->firstOrFail();
        $candidate = HrCandidate::create([
            'organization_id' => $orgId,
            'job_posting_id' => $job->id,
            'name' => 'Meera Nair',
            'email' => 'meera.' . Str::random(5) . '@candidate.test',
            'phone' => '+919811112222',
            'stage' => 'shortlisted',
        ]);
        $application = HrApplication::create([
            'organization_id' => $orgId,
            'job_posting_id' => $job->id,
            'candidate_id' => $candidate->id,
            'stage' => 'shortlisted',
            'source' => 'career_page',
            'applied_at' => now(),
        ]);

        $wf = HrWorkflowDefinition::create([
            'organization_id' => $orgId,
            'name' => 'Engineering Hiring Canvas',
            'category' => 'recruitment',
            'trigger_event' => 'requirement_created',
            'steps_json' => [['order' => 1, 'key' => 'interview', 'title' => 'Interview', 'step_type' => 'interview_round', 'owner_type' => 'hiring_manager']],
            'actions_json' => [],
            'conditions_json' => [],
            'is_active' => true,
            'version' => 1,
            'created_by' => $hrUser->id,
        ]);

        $exec = HrWorkflowExecution::create([
            'organization_id' => $orgId,
            'workflow_definition_id' => $wf->id,
            'trigger_event' => 'requirement_created',
            'idempotency_key' => 'test-exec-' . Str::uuid(),
            'subject_type' => HrWorkflowDefinition::class,
            'subject_id' => $wf->id,
            'status' => 'running',
            'started_at' => now(),
        ]);

        $state = HrWorkflowCandidateState::create([
            'organization_id' => $orgId,
            'workflow_definition_id' => $wf->id,
            'execution_id' => $exec->id,
            'candidate_id' => $candidate->id,
            'candidate_name' => $candidate->name,
            'candidate_email' => $candidate->email,
            'current_node_key' => 'outreach_wait',
            'node_status' => 'pending_reply',
            'match_score' => 92,
            'history_json' => [],
        ]);

        $transition = $this->actingAs($hrUser)->postJson(
            "/admin/hr/api/workflows-studio/{$wf->id}/candidates/{$state->id}/transition",
            [
                'action' => 'move_to_interview',
                'round_type' => 'ai_round',
                'round_name' => 'AI Technical Screening',
                'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
                'interviewer_ids' => [$leadEmp->id],
            ]
        );

        $transition->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'interview')
            ->assertJsonPath('candidate.interview_meta_json.current_round.round_type', 'ai_round')
            ->assertJsonPath('candidate.interview_meta_json.current_round.round_type_label', 'AI-Round')
            ->assertJsonPath('candidate.interview_meta_json.current_round.interviewers.0.id', $leadEmp->id);

        // Verify a real HrInterview record was also synced for the application
        $this->assertDatabaseHas('hr_interviews', [
            'application_id' => $application->id,
            'round_type' => 'ai_round',
            'round_name' => 'AI Technical Screening',
        ]);

        // Schedule a follow-up F2F round while already in interview node
        $secondRound = $this->actingAs($hrUser)->postJson(
            "/admin/hr/api/workflows-studio/{$wf->id}/candidates/{$state->id}/transition",
            [
                'action' => 'schedule_interview_round',
                'round_type' => 'f2f_round',
                'round_name' => 'Onsite F2F Final',
                'location' => 'Bengaluru HQ Room 3',
                'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'interviewer_ids' => [$leadEmp->id, $panelEmp->id],
            ]
        );

        $secondRound->assertOk()
            ->assertJsonPath('candidate.interview_meta_json.current_round.round_type', 'f2f_round')
            ->assertJsonCount(2, 'candidate.interview_meta_json.rounds')
            ->assertJsonCount(2, 'candidate.interview_meta_json.current_round.interviewers');

        // Graph payload exposes organization_employees, interview_round_types, and live node meta
        $graph = $this->actingAs($hrUser)->getJson("/admin/hr/api/workflows-studio/{$wf->id}/graph");
        $graph->assertOk()
            ->assertJsonPath('data.interview_round_types.ai_round', 'AI-Round')
            ->assertJsonPath('data.interview_round_types.f2f_round', 'F2F-Round')
            ->assertJsonPath('data.interview_round_types.virtual_round', 'Virtual Round')
            ->assertJsonPath('data.interview_round_types.managerial_round', 'Managerial-Round')
            ->assertJsonPath('data.interview_round_types.hr_round', 'HR-Round')
            ->assertJsonPath('data.interview_round_types.technical_round', 'Technical-Round');

        $interviewNode = collect($graph->json('data.nodes'))->firstWhere('key', 'interview');
        $this->assertSame(1, $interviewNode['meta']['by_round_type']['f2f_round'] ?? 0);
        $this->assertSame(2, $interviewNode['meta']['assigned_interviewers_count'] ?? 0);
    }
}
