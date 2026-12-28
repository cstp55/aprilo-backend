<?php

namespace App\Services\Sales;

use App\Models\Sales\SalesAutomationRule;
use App\Models\Sales\SalesChannel;
use App\Models\Sales\SalesDripSequence;
use App\Models\Sales\SalesPipelineStage;
use App\Models\Sales\SalesQualificationFlow;
use Illuminate\Support\Str;

class SalesBootstrapService
{
    public const DEFAULT_STAGES = [
        ['name' => 'New', 'slug' => 'new', 'position' => 0, 'color' => '#5B6475'],
        ['name' => 'Qualifying', 'slug' => 'qualifying', 'position' => 1, 'color' => '#0F52BA'],
        ['name' => 'Qualified', 'slug' => 'qualified', 'position' => 2, 'color' => '#0D7A5F'],
        ['name' => 'Proposal', 'slug' => 'proposal', 'position' => 3, 'color' => '#B45309'],
        ['name' => 'Won', 'slug' => 'won', 'position' => 4, 'color' => '#0D7A5F'],
        ['name' => 'Lost', 'slug' => 'lost', 'position' => 5, 'color' => '#6B7280'],
    ];

    public function ensureDefaults(string $organizationId): void
    {
        if (! SalesPipelineStage::where('organization_id', $organizationId)->exists()) {
            foreach (self::DEFAULT_STAGES as $stage) {
                SalesPipelineStage::create([
                    'organization_id' => $organizationId,
                    ...$stage,
                ]);
            }
        }

        if (! SalesQualificationFlow::where('organization_id', $organizationId)->exists()) {
            SalesQualificationFlow::create([
                'organization_id' => $organizationId,
                'name' => 'B2B Inbound BANT Qualification',
                'vertical' => 'b2b',
                'is_active' => true,
                'system_prompt' => 'You are an Aprilo Sales qualification specialist for a B2B company. Keep replies concise (1-3 sentences), natural, and consultative. Gather company name, use case, budget range, and go-live timeline one question at a time.',
                'greeting_text' => 'Hello! Thanks for reaching out. Which company are you contacting us from, and what are you looking to automate?',
                'handoff_message' => 'Everything looks aligned. I have briefed our account executive with your details and marked this priority—they will jump in shortly.',
                'hot_threshold' => 70,
                'warm_threshold' => 40,
                'required_fields' => [
                    ['key' => 'company', 'label' => 'Company Name', 'question' => 'Which company are you reaching out from?', 'weight' => 20, 'required' => true],
                    ['key' => 'useCase', 'label' => 'Primary Use Case', 'question' => 'What core workflow or problem are you looking to automate?', 'weight' => 25, 'required' => true],
                    ['key' => 'budget', 'label' => 'Estimated Budget', 'question' => 'Do you have an approximate monthly or project budget in mind?', 'weight' => 30, 'required' => true],
                    ['key' => 'timeline', 'label' => 'Decision Timeline', 'question' => 'When are you aiming to go live?', 'weight' => 25, 'required' => true],
                ],
            ]);

            SalesQualificationFlow::create([
                'organization_id' => $organizationId,
                'name' => 'E-Commerce Sales & Bulk Inquiry',
                'vertical' => 'ecommerce',
                'is_active' => false,
                'system_prompt' => 'You are an Aprilo Sales assistant for an e-commerce brand. Be helpful and direct. Qualify product interest, quantity, delivery city/pincode, and purchase timeline one question at a time.',
                'greeting_text' => 'Hi! Thanks for messaging us. Which product or collection are you looking for today?',
                'handoff_message' => 'Thanks for sharing those details. Our sales specialist now has your full requirements and will reply shortly with pricing and availability.',
                'hot_threshold' => 70,
                'warm_threshold' => 40,
                'required_fields' => [
                    ['key' => 'productInterest', 'label' => 'Product / Category', 'question' => 'Which product or category are you interested in?', 'weight' => 25, 'required' => true],
                    ['key' => 'quantity', 'label' => 'Quantity / Order Size', 'question' => 'How many units or what order volume are you planning?', 'weight' => 25, 'required' => true],
                    ['key' => 'city', 'label' => 'Delivery City / Pincode', 'question' => 'Which city or pincode should we deliver to?', 'weight' => 20, 'required' => true],
                    ['key' => 'timeline', 'label' => 'Purchase Timeline', 'question' => 'When do you need the order delivered?', 'weight' => 30, 'required' => true],
                ],
            ]);
        }

        if (! SalesChannel::where('organization_id', $organizationId)->where('type', 'web')->exists()) {
            SalesChannel::create([
                'organization_id' => $organizationId,
                'type' => 'web',
                'label' => 'Website Chat Widget',
                'is_active' => true,
                'widget_public_key' => 'apr_sales_'.Str::lower(Str::random(20)),
                'inbound_webhook_key' => 'apr_wh_'.Str::lower(Str::random(24)),
                'allowed_origins' => ['*'],
            ]);
        }

        if (! SalesDripSequence::where('organization_id', $organizationId)->exists()) {
            SalesDripSequence::create([
                'organization_id' => $organizationId,
                'name' => 'Unconverted Lead 3-Step WhatsApp Follow-Up',
                'vertical' => 'b2b',
                'trigger_event' => 'lead_created',
                'is_active' => true,
                'steps' => [
                    [
                        'delay_minutes' => 120,
                        'channel' => 'whatsapp',
                        'message_template' => 'Hi {name}, quick follow-up from our team—would you like a 5-minute walkthrough or custom pricing quote?',
                    ],
                    [
                        'delay_minutes' => 1440,
                        'channel' => 'whatsapp',
                        'message_template' => 'Hi {name}, sharing a quick reminder that we can connect your WhatsApp and CRM pipeline in under 48 hours. Reply YES to reserve a slot.',
                    ],
                    [
                        'delay_minutes' => 4320,
                        'channel' => 'whatsapp',
                        'message_template' => 'Hi {name}, should we keep your inquiry open for this month or check back later?',
                    ],
                ],
            ]);
        }

        if (! SalesAutomationRule::where('organization_id', $organizationId)->exists()) {
            SalesAutomationRule::create([
                'organization_id' => $organizationId,
                'name' => 'Abandoned Cart Instant WhatsApp Recovery',
                'trigger_event' => 'cart.abandoned',
                'conditions' => [
                    ['field' => 'order_value', 'operator' => 'gte', 'value' => 500],
                ],
                'actions' => [
                    [
                        'type' => 'send_whatsapp',
                        'config' => [
                            'message' => 'Hi {name}, you left items worth ₹{order_total} in your cart. Reply HELP if you have any questions or want an instant checkout link.',
                        ],
                    ],
                ],
                'is_active' => true,
            ]);

            SalesAutomationRule::create([
                'organization_id' => $organizationId,
                'name' => 'High-Value Order VIP Proposal Fast-Track',
                'trigger_event' => 'order.placed',
                'conditions' => [
                    ['field' => 'order_value', 'operator' => 'gte', 'value' => 10000],
                ],
                'actions' => [
                    [
                        'type' => 'move_stage',
                        'config' => ['stage_slug' => 'won'],
                    ],
                ],
                'is_active' => true,
            ]);
        }
    }
}
