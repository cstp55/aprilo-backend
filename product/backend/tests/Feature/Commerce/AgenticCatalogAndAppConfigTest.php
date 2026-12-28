<?php

namespace Tests\Feature\Commerce;

use App\Models\EcommerceProduct;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgenticCatalogAndAppConfigTest extends TestCase
{
    use RefreshDatabase;

    private function makeMerchant(string $name): array
    {
        $org = Organization::create([
            'name' => $name,
            'status' => 'active',
        ]);
        $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner', 'description' => 'Owner']);
        $user = User::create([
            'organization_id' => $org->id,
            'name' => $name . ' Owner',
            'email' => Str::slug($name) . '.' . Str::random(5) . '@aprilo.test',
            'password' => bcrypt('password'),
            'role_id' => $role->id,
            'role_slug' => 'owner',
            'status' => 'active',
        ]);

        return [$org, $user];
    }

    public function test_merchant_can_create_enrich_pim_sku_and_serve_agentic_catalog_and_whitelabel_config(): void
    {
        [$org, $user] = $this->makeMerchant('FreshMart Grocery');
        Sanctum::actingAs($user);

        // 1. Configure White-Label Storefront App
        $this->putJson('/api/v1/commerce/app-config', [
            'display_name' => 'FreshMart Express',
            'slug' => 'freshmart-express',
            'vertical' => 'grocery',
            'primary_color' => '#16A765',
            'accent_color' => '#172A35',
            'currency' => 'INR',
            'cod_enabled' => true,
            'razorpay_enabled' => true,
            'delivery_enabled' => true,
            'min_order_amount' => 199,
            'delivery_fee' => 25,
        ])->assertOk()
            ->assertJsonPath('data.slug', 'freshmart-express')
            ->assertJsonPath('data.vertical', 'grocery');

        // 2. Create PIM SKU with auto_enrich=true (price/HSN preserved)
        $create = $this->postJson('/api/v1/commerce/pim/products', [
            'title' => 'Organic Basmati Rice 5kg',
            'sku' => 'FM-RICE-5KG',
            'vertical_type' => 'grocery',
            'brand' => 'FreshMart Farms',
            'hsn_code' => '10063020',
            'price' => 649.00,
            'inventory_quantity' => 42,
            'unit_label' => '5kg bag',
            'min_order_qty' => 1,
            'auto_enrich' => true,
        ])->assertCreated();

        $productId = $create->json('data.id');
        $this->assertSame('enriched', $create->json('data.ai_enrichment_status'));
        $this->assertSame('10063020', $create->json('data.hsn_code'));
        $this->assertEquals(649.0, (float) $create->json('data.price'));

        // 3. Public Machine-Readable Agentic Catalog Feed (Schema.org JSON-LD + MCP)
        $feed = $this->getJson('/api/v1/commerce/freshmart-express/agent-catalog.json');
        $feed->assertOk()
            ->assertHeader('ETag')
            ->assertJsonPath('protocol', 'aprilo-agentic-catalog-mcp')
            ->assertJsonPath('merchant.name', 'FreshMart Express')
            ->assertJsonPath('merchant.vertical', 'grocery')
            ->assertJsonPath('total_items', 1)
            ->assertJsonPath('items.0.sku', 'FM-RICE-5KG')
            ->assertJsonPath('items.0.json_ld.@type', 'Product')
            ->assertJsonPath('items.0.json_ld.offers.priceCurrency', 'INR');

        // 4. Public White-Label App Config boot payload
        $this->getJson('/api/v1/commerce/freshmart-express/app-config')
            ->assertOk()
            ->assertJsonPath('data.display_name', 'FreshMart Express')
            ->assertJsonPath('data.vertical', 'grocery')
            ->assertJsonPath('data.theme.primary_color', '#16A765')
            ->assertJsonPath('data.features.delivery_enabled', true);

        // 5. Cross-Tenant Isolation: Merchant B cannot enrich Merchant A's SKU
        [, $otherUser] = $this->makeMerchant('Rival Store');
        Sanctum::actingAs($otherUser);
        $this->postJson("/api/v1/commerce/pim/products/{$productId}/enrich")
            ->assertForbidden();
    }
}
