<?php

namespace Tests\Feature\Sales;

use App\Models\Organization;
use App\Models\Sales\SalesConversation;
use App\Models\Sales\SalesDripEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApriloSalesApiTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgUser(string $orgName, string $email): array
    {
        $org = Organization::create([
            'name' => $orgName,
            'status' => 'active',
        ]);

        $user = User::create([
            'organization_id' => $org->id,
            'name' => $orgName.' Owner',
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'role' => 'owner',
            'status' => 'active',
        ]);

        return [$org, $user];
    }

    public function test_whatsapp_webhook_signature_idempotency_hybrid_ai_and_human_takeover(): void
    {
        [$org, $user] = $this->createOrgUser('Apex B2B', 'owner@apex.test');

        // 1. Configure WhatsApp Cloud API credentials with app_secret
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/sales/channels/whatsapp', [
                'phone_number_id' => '100000001',
                'waba_id' => '200000002',
                'access_token' => 'EAAG_test_permanent_token_123456',
                'app_secret' => 'meta_secret_xyz',
                'verify_token' => 'verify_me_123',
            ])
            ->assertCreated();

        // 2. Meta GET verification challenge
        $this->get("/api/v1/sales/webhooks/whatsapp/{$org->id}?hub.mode=subscribe&hub.verify_token=verify_me_123&hub.challenge=998877")
            ->assertOk()
            ->assertSeeText('998877');

        // 3. Invalid signature rejected with 401
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'metadata' => ['phone_number_id' => '100000001'],
                        'contacts' => [['wa_id' => '919876543210', 'profile' => ['name' => 'Priya Sharma']]],
                        'messages' => [[
                            'id' => 'wamid.test_001',
                            'from' => '919876543210',
                            'type' => 'text',
                            'text' => ['body' => 'Hi, we are Verma Corp. Budget is ₹2.5L and we need WhatsApp automation in 2 weeks ASAP.'],
                        ]],
                    ],
                ]],
            ]],
        ];
        $raw = json_encode($payload);

        $this->call('POST', "/api/v1/sales/webhooks/whatsapp/{$org->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid',
        ], $raw)->assertStatus(401);

        // 4. Valid signature processes lead + Hybrid AI scores HOT
        $validSig = 'sha256='.hash_hmac('sha256', $raw, 'meta_secret_xyz');
        $this->call('POST', "/api/v1/sales/webhooks/whatsapp/{$org->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $validSig,
        ], $raw)->assertOk()->assertJson(['received' => 1, 'processed' => 1]);

        // 5. Duplicate wamid is idempotently ignored
        $this->call('POST', "/api/v1/sales/webhooks/whatsapp/{$org->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $validSig,
        ], $raw)->assertOk()->assertJson(['received' => 1, 'processed' => 0]);

        $conv = SalesConversation::with(['deal', 'messages'])->where('organization_id', $org->id)->firstOrFail();
        $this->assertEquals('hot', $conv->deal->score_tier);
        $this->assertGreaterThanOrEqual(70, $conv->deal->lead_score);
        $this->assertCount(2, $conv->messages); // 1 inbound + 1 AI reply

        // 6. Human rep reply pauses AI
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/sales/conversations/{$conv->id}/reply", [
                'body' => 'Hi Priya, this is Arjun from sales—sending your proposal now.',
            ])
            ->assertCreated()
            ->assertJson(['ai_paused' => true]);

        $this->assertTrue($conv->fresh()->ai_paused);
    }

    public function test_phase2_broadcasts_drips_analytics_and_cross_tenant_isolation(): void
    {
        [$orgA, $userA] = $this->createOrgUser('Org Alpha', 'alpha@test.com');
        [$orgB, $userB] = $this->createOrgUser('Org Beta', 'beta@test.com');

        // Bootstrap Org A & ingest a Meta Lead Ad lead
        $channelsRes = $this->actingAs($userA, 'sanctum')
            ->getJson('/api/v1/sales/channels')
            ->assertOk();
        $inboundKey = collect($channelsRes->json('channels'))->firstWhere('type', 'web')['inbound_webhook_key'];

        $this->withHeader('X-Aprilo-Key', $inboundKey)
            ->postJson("/api/v1/sales/webhooks/meta-leads/{$orgA->id}", [
                'leadgen_id' => 'meta_lg_101',
                'full_name' => 'Rohan Mehta',
                'phone_number' => '919811122233',
                'campaign_name' => 'Diwali B2B Promo',
            ])
            ->assertCreated()
            ->assertJson(['synced' => true]);

        // Cross-tenant isolation: Org B cannot read Org A's conversation
        $convA = SalesConversation::where('organization_id', $orgA->id)->firstOrFail();
        $this->actingAs($userB, 'sanctum')
            ->getJson("/api/v1/sales/conversations/{$convA->id}")
            ->assertStatus(403);

        // Phase 2: Create & dispatch WhatsApp Broadcast Campaign
        $this->actingAs($userA, 'sanctum')
            ->postJson('/api/v1/sales/campaigns', [
                'name' => 'Q4 Demo Offer',
                'audience_segment' => 'leads',
                'message_text' => 'Hi {name}, book a 5-min Aprilo Sales walkthrough this week.',
                'dispatch_now' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('campaign.status', 'completed');

        // Phase 2: Force drip enrollment due & run due drips
        SalesDripEnrollment::where('organization_id', $orgA->id)->update(['next_run_at' => now()->subMinute()]);
        $this->actingAs($userA, 'sanctum')
            ->postJson('/api/v1/sales/drips/run-due')
            ->assertOk()
            ->assertJson(['processed' => 1, 'sent' => 1]);

        // Phase 2: Conversion analytics summary scoped strictly to Org A
        $this->actingAs($userA, 'sanctum')
            ->getJson('/api/v1/sales/analytics/summary')
            ->assertOk()
            ->assertJsonPath('overview.total_leads', 1)
            ->assertJsonPath('automation.broadcast_accepted', 1);

        // Org B analytics must show 0 leads (no cross-tenant leakage)
        $this->actingAs($userB, 'sanctum')
            ->getJson('/api/v1/sales/analytics/summary')
            ->assertOk()
            ->assertJsonPath('overview.total_leads', 0);
    }
}
