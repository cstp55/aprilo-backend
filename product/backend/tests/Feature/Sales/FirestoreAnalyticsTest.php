<?php

namespace Tests\Feature\Sales;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirestoreAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_analytics_tab_aggregates_firestore_product_and_country_visits(): void
    {
        Http::fake([
            '*/documents/product_analytics?*' => Http::response([
                'documents' => [
                    [
                        'name' => 'projects/aprilo-infotech/databases/(default)/documents/product_analytics/aprilo-sales',
                        'fields' => [
                            'productSlug' => ['stringValue' => 'aprilo-sales'],
                            'productName' => ['stringValue' => 'Aprilo Sales'],
                            'category' => ['stringValue' => 'Revenue & Growth'],
                            'lastPath' => ['stringValue' => '/products/aprilo-sales'],
                            'lastCountry' => ['stringValue' => 'IN'],
                            'totalVisits' => ['integerValue' => '142'],
                        ],
                    ],
                ],
            ], 200),
            '*/documents/product_analytics/aprilo-sales/countries?*' => Http::response([
                'documents' => [
                    [
                        'name' => 'projects/aprilo-infotech/databases/(default)/documents/product_analytics/aprilo-sales/countries/IN',
                        'fields' => [
                            'productSlug' => ['stringValue' => 'aprilo-sales'],
                            'countryCode' => ['stringValue' => 'IN'],
                            'countryName' => ['stringValue' => 'India'],
                            'visits' => ['integerValue' => '110'],
                        ],
                    ],
                    [
                        'name' => 'projects/aprilo-infotech/databases/(default)/documents/product_analytics/aprilo-sales/countries/US',
                        'fields' => [
                            'productSlug' => ['stringValue' => 'aprilo-sales'],
                            'countryCode' => ['stringValue' => 'US'],
                            'countryName' => ['stringValue' => 'United States'],
                            'visits' => ['integerValue' => '32'],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $org = Organization::create(['name' => 'Aprilo Platform', 'status' => 'active']);
        $superAdmin = User::create([
            'organization_id' => $org->id,
            'name' => 'Super Admin',
            'email' => 'super@apriloinfotech.com',
            'password' => Hash::make('Password123!'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin)
            ->get('/admin/super/analytics?refresh=1')
            ->assertOk()
            ->assertSee('Aprilo Sales')
            ->assertSee('142')
            ->assertSee('India')
            ->assertSee('United States');
    }
}
