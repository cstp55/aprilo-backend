<?php

namespace Tests\Feature\Sales;

use App\Models\Organization;
use App\Models\Sales\SalesAutomationRule;
use App\Models\Sales\SalesDeal;
use App\Models\User;
use Database\Seeders\ApriloSalesProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApriloSalesPhase3Test extends TestCase
{
    use RefreshDatabase;

    private function createOrgUser(string $orgName, string $email): array
    {
        $org = Organization::create(['name' => $orgName, 'status' => 'active']);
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

    public function test_product_catalog_seeder_and_public_endpoint(): void
    {
        $this->seed(ApriloSalesProductSeeder::class);

        $this->getJson('/api/v1/sales/catalog')
            ->assertOk()
            ->assertJsonPath('product.slug', 'aprilo-sales')
            ->assertJsonCount(3, 'product.plans');
    }

    public function test_shopify_hmac_abandoned_cart_and_magento_vip_automation_rules(): void
    {
        [$orgA, $userA] = $this->createOrgUser('Kicks D2C', 'owner@kicks.test');
        [$orgB, $userB] = $this->createOrgUser('Other Store', 'owner@other.test');

        // 1. Connect Shopify store with webhook HMAC secret
        $this->actingAs($userA, 'sanctum')
            ->postJson('/api/v1/sales/commerce/connections', [
                'platform' => 'shopify',
                'store_name' => 'Kicks India Shopify',
                'store_url' => 'https://kicksindia.myshopify.com',
                'api_secret' => 'shpss_secret_123',
            ])
            ->assertCreated();

        // 2. Invalid Shopify HMAC rejected
        $shopifyPayload = json_encode([
            'id' => 987654321,
            'total_price' => '4500.00',
            'email' => 'meera@buyer.test',
            'phone' => '919822334455',
            'customer' => ['first_name' => 'Meera', 'last_name' => 'Joshi'],
        ]);

        $this->call('POST', "/api/v1/sales/webhooks/shopify/{$orgA->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => 'checkouts/create',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => 'bad_hmac',
        ], $shopifyPayload)->assertStatus(401);

        // 3. Valid Shopify HMAC ingests abandoned cart & triggers default recovery automation rule
        $validHmac = base64_encode(hash_hmac('sha256', $shopifyPayload, 'shpss_secret_123', true));
        $this->call('POST', "/api/v1/sales/webhooks/shopify/{$orgA->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => 'checkouts/create',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $validHmac,
        ], $shopifyPayload)
            ->assertOk()
            ->assertJsonPath('trigger', 'cart.abandoned')
            ->assertJsonPath('automation.matched_rules', 1);

        // 4. Magento 2 high-value order triggers VIP fast-track rule -> moves deal to Won
        $channelsRes = $this->actingAs($userA, 'sanctum')->getJson('/api/v1/sales/channels')->assertOk();
        $inboundKey = collect($channelsRes->json('channels'))->firstWhere('type', 'web')['inbound_webhook_key'];

        $this->withHeader('X-Aprilo-Key', $inboundKey)
            ->postJson("/api/v1/sales/webhooks/magento/{$orgA->id}", [
                'event' => 'sales_order_place_after',
                'increment_id' => 'MAG-2026-0099',
                'customer_name' => 'Vikram Enterprises',
                'customer_phone' => '919800112233',
                'grand_total' => 25000,
            ])
            ->assertOk()
            ->assertJsonPath('trigger', 'order.placed')
            ->assertJsonPath('automation.matched_rules', 1);

        $vipDeal = SalesDeal::with('stage')
            ->where('organization_id', $orgA->id)
            ->where('estimated_value', 25000)
            ->firstOrFail();
        $this->assertEquals('won', $vipDeal->stage->slug);

        // 5. Cross-tenant isolation on automation rules
        $ruleA = SalesAutomationRule::where('organization_id', $orgA->id)->firstOrFail();
        $this->actingAs($userB, 'sanctum')
            ->patchJson("/api/v1/sales/automations/{$ruleA->id}", ['is_active' => false])
            ->assertStatus(403);
    }
}
