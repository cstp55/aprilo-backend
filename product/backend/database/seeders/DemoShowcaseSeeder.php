<?php

namespace Database\Seeders;

use App\Models\MarketingLead;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent Demo Environment Seeder for demo.apriloinfotech.com
 *
 * Run via:
 *   php artisan db:seed --class=DemoShowcaseSeeder --force
 *
 * Populates clean, realistic showcase records across all 3 Aprilo divisions:
 *  - Core Roles, Permissions, Products & Plans
 *  - Aprilo HR (NovaTech & Aprilo Infotech HR demo consoles)
 *  - Aprilo Sales & WhatsApp CRM
 *  - Sample Christmas 6-Months-Free Campaign Demo Leads
 */
class DemoShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            ProductsAndPlansSeeder::class,
            ApriloSalesProductSeeder::class,
            NovaTechDemoTenantSeeder::class,
            ApriloInfotechHrDemoSeeder::class,
        ]);

        if (! Schema::hasTable('marketing_leads')) {
            return;
        }

        $demoLeads = [
            [
                'email' => 'sharma.kirana@demo.apriloinfotech.com',
                'name' => 'Ramesh Sharma',
                'phone' => '919820011223',
                'company_name' => 'Sharma Kirana & Supermarket (Lucknow)',
                'target_product' => 'Aprilo POS',
                'current_operation' => 'Operate Retail Store / Supermarket',
                'operation_scale' => '2 – 5 Stores',
                'how_found' => 'WhatsApp / Poster Campaign',
            ],
            [
                'email' => 'patel.distributors@demo.apriloinfotech.com',
                'name' => 'Suresh Patel',
                'phone' => '919898022334',
                'company_name' => 'Patel Wholesale Hub (Surat)',
                'target_product' => 'TradeFlow',
                'current_operation' => 'Distributor / Wholesaler',
                'operation_scale' => '50 – 250 Retailers',
                'how_found' => 'Facebook / Instagram Campaign',
            ],
            [
                'email' => 'spicegarden@demo.apriloinfotech.com',
                'name' => 'Ananya Verma',
                'phone' => '919811033445',
                'company_name' => 'Spice Garden Cloud Kitchen (Noida)',
                'target_product' => 'Own Brand E-Commerce App',
                'current_operation' => 'Restaurant / Cloud Kitchen',
                'operation_scale' => 'Dine-in + Local Delivery',
                'how_found' => 'Google Paid Ad',
            ],
            [
                'email' => 'meera.hr@demo.apriloinfotech.com',
                'name' => 'Meera Nair',
                'phone' => '919845044556',
                'company_name' => 'NovaTech Solutions Pvt. Ltd. (Bengaluru)',
                'target_product' => 'Aprilo HR',
                'current_operation' => 'Corporate / Growing Team (HR)',
                'operation_scale' => '101 – 500 Employees',
                'how_found' => 'LinkedIn',
            ],
        ];

        foreach ($demoLeads as $item) {
            MarketingLead::query()->updateOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['name'],
                    'phone' => $item['phone'],
                    'company_name' => $item['company_name'],
                    'status' => 'lead',
                    'target_product' => $item['target_product'],
                    'preferred_channel' => 'whatsapp',
                    'last_campaign_name' => 'Christmas Offer: 6 Months Free',
                    'conversion_notes' => "Demo Showcase Record | Operating: {$item['current_operation']} ({$item['operation_scale']}) | Found Via: {$item['how_found']}",
                    'tags' => ['demo_seed', 'christmas_6m_free', 'website_lead'],
                    'metadata' => [
                        'current_operation' => $item['current_operation'],
                        'operation_scale' => $item['operation_scale'],
                        'campaign_offer' => 'Christmas Offer: 6 Months Free',
                        'how_found' => $item['how_found'],
                        'visitor_country' => 'India (IN)',
                        'device_type' => 'Mobile',
                        'source' => 'Demo Showcase Seeder',
                    ],
                ]
            );
        }
    }
}
