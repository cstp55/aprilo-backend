<?php

namespace Tests\Feature\Hr;

use App\Models\HrCandidate;
use App\Models\HrHiringRequirement;
use App\Models\HrRequirementSkill;
use App\Models\Organization;
use App\Models\User;
use App\Services\Hr\Connectors\RecruitmentConnectorRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HrSourcingPluginsAndDeduplicationTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgOwner(string $name, string $email): array
    {
        $org = Organization::create(['name' => $name, 'status' => 'active']);
        $user = User::create([
            'organization_id' => $org->id,
            'name' => $name.' HR Owner',
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'role' => 'owner',
            'status' => 'active',
        ]);

        return [$org, $user];
    }

    public function test_configure_linkedin_naukri_web_search_custom_plugin_and_zero_duplicate_ingest(): void
    {
        [$orgA, $userA] = $this->createOrgOwner('Aprilo HR Org', 'hr@aprilo.test');
        [$orgB, $userB] = $this->createOrgOwner('Other HR Org', 'hr@other.test');

        // 1. Ensure default sources include linkedin_recruiter, naukri_rms, web_search
        $list = $this->actingAs($userA, 'sanctum')
            ->getJson('/api/v1/hr/sources')
            ->assertOk()
            ->json('data');

        $linkedIn = collect($list)->firstWhere('provider_key', 'linkedin_recruiter');
        $naukri = collect($list)->firstWhere('provider_key', 'naukri_rms');
        $webSearch = collect($list)->firstWhere('provider_key', 'web_search');

        $this->assertNotNull($linkedIn);
        $this->assertNotNull($naukri);
        $this->assertNotNull($webSearch);

        // 2. Configure LinkedIn & verify secret is encrypted & masked on response
        $this->actingAs($userA, 'sanctum')
            ->putJson("/api/v1/hr/sources/{$linkedIn['id']}", [
                'plugin_endpoint_url' => 'https://linkedin-plugin.test/api/search',
                'access_token' => 'li_secret_token_999',
                'recruiter_org_urn' => 'urn:li:organization:555',
            ])
            ->assertOk()
            ->assertJsonPath('data.has_access_token', true)
            ->assertJsonMissingPath('data.config.access_token_encrypted');

        // 3. Configure Web Search (SerpAPI) & test search execution
        $this->actingAs($userA, 'sanctum')
            ->putJson("/api/v1/hr/sources/{$webSearch['id']}", [
                'engine' => 'serpapi',
                'api_key' => 'serp_test_key_123',
                'target_domains' => 'linkedin.com/in, github.com',
            ])
            ->assertOk();

        // 4. Register a future Custom Plugin ("Foundit Talent Plugin") dynamically
        $custom = $this->actingAs($userA, 'sanctum')
            ->postJson('/api/v1/hr/sources/plugins', [
                'display_name' => 'Foundit Talent Plugin',
                'plugin_endpoint_url' => 'https://foundit-plugin.test/v1/search',
                'http_method' => 'POST',
                'auth_type' => 'bearer',
                'api_key' => 'foundit_secret_777',
                'response_items_path' => 'results',
                'field_map' => [
                    'name' => 'full_name',
                    'email' => 'contact.email',
                    'skills' => 'tags',
                ],
            ])
            ->assertCreated()
            ->json('data');

        // 5. Mock HTTP search for Web Search & Custom Plugin
        Http::fake([
            'https://serpapi.com/search.json*' => Http::response([
                'organic_results' => [[
                    'title' => 'Chandan Singh - Senior Java Backend Lead',
                    'link' => 'https://www.linkedin.com/in/chandan-java',
                    'snippet' => 'Senior Java Spring Boot Microservices architect in Bangalore.',
                ]],
            ], 200),
            'https://foundit-plugin.test/v1/search' => Http::response([
                'results' => [[
                    'id' => 'fnd_42',
                    'full_name' => 'Ananya Verma',
                    'contact' => ['email' => 'ananya@dev.test'],
                    'tags' => ['Java', 'Spring Boot'],
                ]],
            ], 200),
        ]);

        $req = HrHiringRequirement::create([
            'organization_id' => $orgA->id,
            'requirement_code' => 'HR-REQ-9001',
            'title' => 'Senior Java Backend',
            'location' => 'Bangalore',
            'status' => 'approved',
            'created_by' => $userA->id,
        ]);
        $skill = HrRequirementSkill::create([
            'organization_id' => $orgA->id,
            'requirement_id' => $req->id,
            'skill_name' => 'Java',
            'category' => 'mandatory',
            'weight' => 50,
        ]);

        /** @var RecruitmentConnectorRegistry $registry */
        $registry = app(RecruitmentConnectorRegistry::class);
        $webConn = \App\Models\HrSourceConnection::findOrFail($webSearch['id']);
        $webResults = $registry->resolve('web_search', $webConn)->search($webConn, $req, collect([$skill]));
        $this->assertCount(1, $webResults);
        $this->assertEquals('Chandan Singh', $webResults[0]['candidate_name']);

        $customConn = \App\Models\HrSourceConnection::findOrFail($custom['id']);
        $customResults = $registry->resolve($customConn->provider_key, $customConn)->search($customConn, $req, collect([$skill]));
        $this->assertCount(1, $customResults);
        $this->assertEquals('Ananya Verma', $customResults[0]['candidate_name']);

        // 6. Zero-Duplicate Candidate Ingestion across LinkedIn + Naukri + Web Search
        $this->actingAs($userA, 'sanctum')
            ->postJson("/api/v1/hr/sources/{$linkedIn['id']}/ingest", [
                'candidates' => [[
                    'name' => 'Chandan Singh',
                    'email' => 'chandan@java.test',
                    'phone' => '9876543210',
                    'profile_url' => 'https://www.linkedin.com/in/chandan-java/',
                    'skills' => ['Java', 'Spring Boot'],
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.merged', 0);

        // Same candidate from Naukri with +91 prefix & new skill Kafka -> MERGED, not duplicated
        $this->actingAs($userA, 'sanctum')
            ->postJson("/api/v1/hr/sources/{$naukri['id']}/ingest", [
                'candidates' => [[
                    'name' => 'Chandan Singh',
                    'phone' => '+91-98765-43210',
                    'skills' => ['Kafka', 'Java'],
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.merged', 1);

        // Same candidate from Web Search matching by profile_url only -> MERGED, not duplicated
        $this->actingAs($userA, 'sanctum')
            ->postJson("/api/v1/hr/sources/{$webSearch['id']}/ingest", [
                'candidates' => [[
                    'name' => 'Chandan Singh',
                    'profile_url' => 'http://linkedin.com/in/chandan-java?trk=public',
                    'skills' => ['Microservices'],
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.merged', 1);

        $this->assertEquals(1, HrCandidate::where('organization_id', $orgA->id)->count());
        $cand = HrCandidate::where('organization_id', $orgA->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(['Java', 'Spring Boot', 'Kafka', 'Microservices'], $cand->skills);

        // 7. Cross-tenant isolation: Org B cannot modify Org A's plugin
        $this->actingAs($userB, 'sanctum')
            ->putJson("/api/v1/hr/sources/{$linkedIn['id']}", ['client_id' => 'hijack'])
            ->assertStatus(403);
    }
}
