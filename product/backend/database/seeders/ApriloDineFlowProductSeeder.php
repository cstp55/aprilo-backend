<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Platform\PlatformFeature;
use App\Models\Platform\PlatformPlanFeature;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Idempotent: registers Aprilo DineFlow product, plans, feature master and
 * the plan-feature matrix. Safe to re-run.
 */
class ApriloDineFlowProductSeeder extends Seeder
{
    public function run(): void
    {
        $product = Product::updateOrCreate(
            ['slug' => 'aprilo-dineflow'],
            [
                'name' => 'Aprilo DineFlow',
                'category' => 'restaurant',
                'product_type' => 'saas',
                'platform' => 'web',
                'short_description' => 'Restaurant POS, KOT/KDS, inventory, online ordering and GST billing for cafes, QSRs and cloud kitchens.',
                'description' => 'Aprilo DineFlow is the restaurant operations platform of the Aprilo family: POS, KOT, kitchen display, inventory, reports and extensions, governed by the Aprilo Platform licence and entitlement system.',
                'price' => 1499.00,
                'currency' => 'INR',
                'version' => '0.1.0',
                'status' => 'active',
                'featured' => false,
                'best_seller' => false,
                'is_active' => true,
                'sort_order' => 6,
                'features' => ['POS & KOT', 'Kitchen Display', 'Inventory', 'GST billing', 'Extension marketplace'],
            ]
        );

        $plans = [
            'dineflow-starter' => ['Starter', 1499, 1, 1, 3],
            'dineflow-growth' => ['Growth', 3499, 2, 2, 10],
            'dineflow-scale' => ['Scale', 8999, 3, 10, 50],
            'dineflow-enterprise' => ['Enterprise', 24999, 4, null, null],
        ];

        $planModels = [];
        foreach ($plans as $slug => [$name, $price, $order]) {
            $planModels[$slug] = Plan::updateOrCreate(
                ['slug' => $slug],
                [
                    'product_id' => $product->id,
                    'name' => $name,
                    'billing_cycle' => 'monthly',
                    'price' => $price,
                    'currency' => 'INR',
                    'trial_period_days' => 14,
                    'request_limit' => 0,
                    'is_popular' => $slug === 'dineflow-growth',
                    'is_active' => true,
                    'sort_order' => $order,
                    'features' => [],
                ]
            );
        }

        // code => [name, module, type, default, per-plan values (starter, growth, scale, enterprise)]
        $matrix = [
            'dineflow.pos' => ['POS', 'pos', 'boolean', false, [true, true, true, true]],
            'dineflow.kot' => ['KOT', 'kot', 'boolean', false, [true, true, true, true]],
            'dineflow.kds' => ['Kitchen Display', 'kds', 'boolean', false, [false, true, true, true]],
            'dineflow.inventory.basic' => ['Basic inventory', 'inventory', 'boolean', false, [true, true, true, true]],
            'dineflow.inventory.advanced' => ['Advanced inventory', 'inventory', 'boolean', false, [false, true, true, true]],
            'dineflow.online_ordering' => ['Online ordering', 'online', 'boolean', false, [false, true, true, true]],
            'dineflow.aggregator_integration' => ['Aggregator integration', 'aggregators', 'boolean', false, [false, false, false, false]],
            'dineflow.reports.advanced' => ['Advanced reports', 'reports', 'boolean', false, [false, true, true, true]],
            'dineflow.extensions.custom' => ['Custom extensions', 'extensions', 'boolean', false, [false, true, true, true]],
            'dineflow.deployment.dedicated' => ['Dedicated deployment', 'platform', 'boolean', false, [false, false, false, true]],
            'dineflow.limit.outlets' => ['Outlet limit', 'platform', 'limit', 1, [1, 2, 10, null]],
            'dineflow.limit.users' => ['User limit', 'platform', 'limit', 3, [3, 10, 50, null]],

            // Growth Suite (approved AI growth strategy). Paid items are false by default and
            // are enabled per tenant through the "DineFlow Grow" add-on override.
            'dineflow.crm.memory' => ['Customer memory (basic facts)', 'growth', 'boolean', false, [true, true, true, true]],
            'dineflow.feedback.qr' => ['Feedback via QR/receipt', 'growth', 'boolean', false, [true, true, true, true]],
            'dineflow.feedback.ai' => ['AI feedback intelligence', 'growth', 'boolean', false, [false, false, false, false]],
            'dineflow.journeys.basic' => ['Birthday and anniversary journeys', 'growth', 'boolean', false, [true, true, true, true]],
            'dineflow.journeys.festival' => ['Festival journeys', 'growth', 'boolean', false, [false, true, true, true]],
            'dineflow.winback' => ['Win-back engine', 'growth', 'boolean', false, [false, false, false, false]],
            'dineflow.campaigns.ai' => ['AI campaign builder', 'growth', 'boolean', false, [false, false, false, false]],
            'dineflow.reviews' => ['Review management', 'growth', 'boolean', false, [false, false, false, false]],
            'dineflow.growth.dashboard' => ['Growth dashboard (basic)', 'growth', 'boolean', false, [true, true, true, true]],
            'dineflow.growth.dashboard.advanced' => ['Growth dashboard (CLV, attribution)', 'growth', 'boolean', false, [false, false, false, false]],
            'dineflow.recommendations.basic' => ['Frequently bought together', 'growth', 'boolean', false, [true, true, true, true]],
            'dineflow.recommendations.personal' => ['Personalised upsell', 'growth', 'boolean', false, [false, false, false, false]],
            'dineflow.assistant' => ['AI business assistant', 'growth', 'boolean', false, [false, false, true, true]],
            'dineflow.credits.ai' => ['Included AI/message credits per month', 'growth', 'limit', 0, [0, 0, 0, 0]],
        ];

        $planOrder = array_keys($plans);

        foreach ($matrix as $code => [$name, $module, $type, $default, $values]) {
            $feature = PlatformFeature::updateOrCreate(
                ['feature_code' => $code],
                [
                    'product_id' => $product->id,
                    'module_code' => $module,
                    'name' => $name,
                    'feature_type' => $type,
                    'default_value_json' => $default,
                    'is_active' => true,
                ]
            );

            foreach ($planOrder as $i => $planSlug) {
                PlatformPlanFeature::updateOrCreate(
                    ['plan_id' => $planModels[$planSlug]->id, 'feature_id' => $feature->id],
                    ['value_json' => $values[$i]]
                );
            }
        }
    }
}
