<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ApriloSalesProductSeeder extends Seeder
{
    public function run(): void
    {
        $product = Product::updateOrCreate(
            ['slug' => 'aprilo-sales'],
            [
                'name' => 'Aprilo Sales',
                'category' => 'Revenue & CRM Automation',
                'product_type' => 'saas',
                'platform' => 'web',
                'short_description' => 'Autonomous inbound sales, Hybrid AI lead qualification, WhatsApp Cloud API campaigns, and automated CRM pipelines.',
                'description' => 'Turn WhatsApp, website chat, Meta Lead Ads, Shopify, and Magento 2 traffic into qualified revenue with deterministic Hybrid AI qualification, broadcast campaigns, drip follow-ups, and one-click human takeover.',
                'price' => 1499.00,
                'currency' => 'INR',
                'version' => '1.0.0',
                'status' => 'active',
                'featured' => true,
                'best_seller' => true,
                'is_active' => true,
                'sort_order' => 2,
                'features' => [
                    'Meta WhatsApp Cloud API & Web Chat Widget',
                    'Hybrid AI Lead Qualification (B2B & E-commerce)',
                    'Automated Kanban Pipeline & One-Click Human Takeover',
                    'WhatsApp Broadcast Campaigns & Drip Follow-Up Sequences',
                    'Native Shopify, Magento 2 & Bidirectional ERP Webhooks',
                ],
            ]
        );

        $plans = [
            [
                'slug' => 'aprilo-sales-starter',
                'name' => 'Starter',
                'billing_cycle' => 'monthly',
                'price' => 1499.00,
                'currency' => 'INR',
                'trial_period_days' => 14,
                'request_limit' => 2500,
                'is_popular' => false,
                'sort_order' => 1,
                'features' => [
                    '1 WhatsApp Cloud API number + Web Widget',
                    'Hybrid AI Lead Qualifier (2,500 messages/mo)',
                    '1 Sales Pipeline & Unified Inbox',
                ],
            ],
            [
                'slug' => 'aprilo-sales-growth',
                'name' => 'Growth',
                'billing_cycle' => 'monthly',
                'price' => 5999.00,
                'currency' => 'INR',
                'trial_period_days' => 14,
                'request_limit' => 15000,
                'is_popular' => true,
                'sort_order' => 2,
                'features' => [
                    'WhatsApp Broadcast Campaigns & Drip Sequences',
                    'Meta Lead Ads, Shopify & Magento 2 Connectors',
                    'Visual Automation Rules & Conversion Analytics',
                ],
            ],
            [
                'slug' => 'aprilo-sales-enterprise',
                'name' => 'Enterprise',
                'billing_cycle' => 'monthly',
                'price' => 19999.00,
                'currency' => 'INR',
                'trial_period_days' => 14,
                'request_limit' => 100000,
                'is_popular' => false,
                'sort_order' => 3,
                'features' => [
                    'Unlimited Automation Rules & Bidirectional ERP Webhooks',
                    'Dedicated Queue Throughput & Custom AI Playbooks',
                    'Priority SLA & Multi-Team Routing',
                ],
            ],
        ];

        foreach ($plans as $planData) {
            Plan::updateOrCreate(
                ['slug' => $planData['slug']],
                [
                    'product_id' => $product->id,
                    'is_active' => true,
                    ...$planData,
                ]
            );
        }
    }
}
