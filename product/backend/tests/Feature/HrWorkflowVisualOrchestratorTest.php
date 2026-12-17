<?php

namespace Tests\Feature;

use App\Models\HrCandidate;
use App\Models\HrJobPosting;
use App\Models\HrWorkflowDefinition;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrWorkflowVisualOrchestratorTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private User $hrAdminA;
    private User $hrAdminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $hrRole = Role::query()->where('slug', 'hr_admin')->firstOrFail();

        $this->orgA = Organization::query()->create(['name' => 'NovaTech Solutions', 'slug' => 'novatech-wf']);
        $this->orgB = Organization::query()->create(['name' => 'Other Corp', 'slug' => 'other-corp-wf']);

        $this->hrAdminA = User::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Helen HR',
            'email' => 'helen@novatech.test',
            'password' => bcrypt('password'),
            'role_slug' => 'hr_admin',
            'role_id' => $hrRole->id,
        ]);

        $this->hrAdminB = User::query()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Bob HR',
            'email' => 'bob@othercorp.test',
            'password' => bcrypt('password'),
            'role_slug' => 'hr_admin',
            'role_id' => $hrRole->id,
        ]);
    }

    public function test_visual_workflow_db_cache_plugins_and_full_candidate_branching_lifecycle(): void
    {
        $job = HrJobPosting::query()->create([
            'organization_id' => $this->orgA->id,
            'title' => 'Senior Java Engineer',
            'slug' => 'senior-java-engineer',
            'description' => 'Spring Boot & Microservices backend role.',
            'status' => 'published',
        ]);

        HrCandidate::query()->create([
            'organization_id' => $this->orgA->id,
            'job_posting_id' => $job->id,
            'name' => 'Aarav Sharma',
            'email' => 'aarav@example.test',
            'normalized_email' => 'aarav@example.test',
            'phone' => '+91-9876543210',
            'location' => 'Hyderabad',
            'experience_years' => 5.5,
            'skills' => ['Java', 'Spring Boot', 'Microservices'],
            'ai_match_score' => 92,
            'source' => 'linkedin_profiles',
        ]);

        HrCandidate::query()->create([
            'organization_id' => $this->orgA->id,
            'job_posting_id' => $job->id,
            'name' => 'Meera Nair',
            'email' => 'meera@example.test',
            'normalized_email' => 'meera@example.test',
            'phone' => '+91-9123456789',
            'location' => 'Bengaluru',
            'experience_years' => 4.0,
            'skills' => ['Java', 'Spring Boot'],
            'ai_match_score' => 84,
            'source' => 'naukri_com',
        ]);

        // 1. Level 1 Table lists starter workflows & default SuperAdmin plugins
        $listRes = $this->actingAs($this->hrAdminA)
            ->getJson('/api/v1/hr/workflows-studio')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'live_metrics', 'attached_plugins_json']],
                'available_plugins',
            ]);

        $workflowId = $listRes->json('data.0.id');
        $pluginKeys = collect($listRes->json('available_plugins'))->pluck('plugin_key')->all();
        $this->assertContains('internal_db', $pluginKeys);
        $this->assertContains('linkedin_profiles', $pluginKeys);
        $this->assertContains('naukri_com', $pluginKeys);
        $this->assertContains('9am_careers', $pluginKeys);

        // 2. Register a new plugin dynamically & attach it to the workflow Discovery node
        $this->actingAs($this->hrAdminA)
            ->postJson('/api/v1/hr/workflows-studio/plugins', [
                'display_name' => 'Foundit Talent Cloud',
                'category' => 'sourcing',
                'provider_type' => 'job_portal',
                'description' => 'Custom job board connector',
            ])
            ->assertCreated();

        $this->actingAs($this->hrAdminA)
            ->putJson("/api/v1/hr/workflows-studio/{$workflowId}/plugins", [
                'plugin_keys' => ['internal_db', 'linkedin_profiles', '9am_careers', 'foundit_talent_cloud'],
            ])
            ->assertOk()
            ->assertJsonPath('data.workflow.attached_plugins_json', [
                'internal_db',
                'linkedin_profiles',
                '9am_careers',
                'foundit_talent_cloud',
            ]);

        // 3. DB-first sync loads both candidates from DB cache without redundant external search
        $syncRes = $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/sync", ['force_sync' => false])
            ->assertOk()
            ->assertJsonPath('sync.cache_hit', true)
            ->assertJsonPath('sync.added_count', 2)
            ->assertJsonPath('data.summary.pending', 2);

        $candidates = $syncRes->json('data.candidates_by_node.hr_approval');
        $this->assertCount(2, $candidates);
        $aaravId = collect($candidates)->firstWhere('candidate_name', 'Aarav Sharma')['id'];
        $meeraId = collect($candidates)->firstWhere('candidate_name', 'Meera Nair')['id'];

        // 4. Force Re-Sync updates last_synced_at and does not duplicate candidates
        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/sync", ['force_sync' => true])
            ->assertOk()
            ->assertJsonPath('sync.force_sync', true)
            ->assertJsonPath('sync.added_count', 0);

        // 5. Candidate 1 (Aarav): Shortlist & Email -> No Reply Call -> Follow-up -> Interview -> Pass -> Hold -> Resume -> Release -> Accept -> Onboarding
        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'shortlist_and_email'])
            ->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'outreach_wait')
            ->assertJsonPath('candidate.node_status', 'pending_reply');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'mark_no_reply_call'])
            ->assertOk()
            ->assertJsonPath('candidate.node_status', 'no_reply_call');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'send_follow_up'])
            ->assertOk()
            ->assertJsonPath('candidate.node_status', 'follow_up_sent')
            ->assertJsonPath('candidate.follow_up_count', 1);

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'move_to_interview'])
            ->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'interview');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'interview_pass'])
            ->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'offer')
            ->assertJsonPath('candidate.node_status', 'offer_pending');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'offer_hold'])
            ->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'offer_hold');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'resume_offer'])
            ->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'offer');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'offer_release'])
            ->assertOk()
            ->assertJsonPath('candidate.node_status', 'offer_released');

        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'offer_accept'])
            ->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'onboarding')
            ->assertJsonPath('candidate.node_status', 'onboarding_started')
            ->assertJsonPath('data.summary.done', 1);

        // 6. Candidate 2 (Meera): Interview Reject -> Stopped count = 1 -> Reopen
        $this->actingAs($this->hrAdminA)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$meeraId}/transition", ['action' => 'interview_reject'])
            ->assertOk()
            ->assertJsonPath('candidate.current_node_key', 'rejected')
            ->assertJsonPath('data.summary.stopped', 1);

        // 7. Cross-tenant isolation check (Org B cannot access Org A's graph or candidates)
        $this->actingAs($this->hrAdminB)
            ->getJson("/api/v1/hr/workflows-studio/{$workflowId}/graph")
            ->assertForbidden();

        $this->actingAs($this->hrAdminB)
            ->postJson("/api/v1/hr/workflows-studio/{$workflowId}/candidates/{$aaravId}/transition", ['action' => 'offer_hold'])
            ->assertForbidden();
    }
}
