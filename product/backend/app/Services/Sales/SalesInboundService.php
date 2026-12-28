<?php

namespace App\Services\Sales;

use App\Models\MarketingLead;
use App\Models\Sales\SalesConversation;
use App\Models\Sales\SalesDeal;
use App\Models\Sales\SalesDripEnrollment;
use App\Models\Sales\SalesDripSequence;
use App\Models\Sales\SalesMessage;
use App\Models\Sales\SalesPipelineStage;
use App\Models\Sales\SalesQualificationFlow;

class SalesInboundService
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
        private readonly HybridQualifierService $qualifier,
        private readonly SalesWhatsAppService $whatsApp,
        private readonly SalesWebhookDispatcher $webhooks,
        private readonly SalesAutomationEngine $automation,
    ) {}

    /**
     * @param  array{
     *     organization_id: string,
     *     channel: string,
     *     body: string,
     *     phone?: ?string,
     *     email?: ?string,
     *     sender_name?: ?string,
     *     external_message_id?: ?string,
     *     phone_number_id?: ?string
     * }  $input
     * @return array<string, mixed>
     */
    public function process(array $input): array
    {
        $orgId = $input['organization_id'];
        $channel = $input['channel'];
        $externalId = $input['external_message_id'] ?? null;

        // 1. Idempotency check
        if ($externalId) {
            $existing = SalesMessage::where('organization_id', $orgId)
                ->where('external_message_id', $externalId)
                ->first();
            if ($existing) {
                return [
                    'deduplicated' => true,
                    'conversation_id' => $existing->conversation_id,
                ];
            }
        }

        $this->bootstrap->ensureDefaults($orgId);

        // 2. Identity resolution on shared marketing_leads table
        $phone = ! empty($input['phone']) ? trim((string) $input['phone']) : null;
        $email = ! empty($input['email']) ? strtolower(trim((string) $input['email'])) : null;

        $lead = null;
        if ($phone) {
            $lead = MarketingLead::where('organization_id', $orgId)
                ->where('phone', $phone)
                ->first();
        }
        if (! $lead && $email) {
            $lead = MarketingLead::where('organization_id', $orgId)
                ->where('email', $email)
                ->first();
        }

        $isNewLead = false;
        if (! $lead) {
            $isNewLead = true;
            $lead = MarketingLead::create([
                'organization_id' => $orgId,
                'name' => $input['sender_name'] ?: ($phone ?: ($email ?: 'Inbound Lead')),
                'phone' => $phone,
                'email' => $email,
                'status' => 'lead',
                'target_product' => 'Aprilo Sales',
                'preferred_channel' => $channel === 'whatsapp' ? 'whatsapp' : 'both',
                'last_contacted_at' => now(),
            ]);
        } elseif (! empty($input['sender_name']) && ($lead->name === $lead->phone || empty($lead->name))) {
            $lead->update(['name' => $input['sender_name']]);
        }

        // 3. Find or create open conversation + deal
        $conversation = SalesConversation::where('organization_id', $orgId)
            ->where('lead_id', $lead->id)
            ->where('channel', $channel)
            ->where('status', '!=', 'closed')
            ->first();

        $stages = SalesPipelineStage::where('organization_id', $orgId)
            ->orderBy('position')
            ->get();
        $firstStage = $stages->first();

        if (! $conversation) {
            $conversation = SalesConversation::create([
                'organization_id' => $orgId,
                'lead_id' => $lead->id,
                'channel' => $channel,
                'status' => 'open',
                'ai_paused' => false,
                'current_step' => 'greeting',
                'extracted_data' => [],
                'last_message_at' => now(),
            ]);
        }

        $deal = $conversation->deal;
        if (! $deal && $firstStage) {
            $deal = SalesDeal::create([
                'organization_id' => $orgId,
                'lead_id' => $lead->id,
                'conversation_id' => $conversation->id,
                'stage_id' => $firstStage->id,
                'title' => sprintf('%s (%s)', $lead->name ?: 'Lead', strtoupper($channel)),
            ]);
        }

        if ($isNewLead) {
            $this->webhooks->dispatch($orgId, 'lead.created', [
                'lead_id' => $lead->id,
                'conversation_id' => $conversation->id,
                'deal_id' => $deal?->id,
                'channel' => $channel,
                'name' => $lead->name,
                'phone' => $lead->phone,
                'email' => $lead->email,
            ]);

            $this->enrollMatchingDrips($orgId, 'lead_created', $lead->id, $conversation->id);
        }

        // 4. Persist inbound message
        SalesMessage::create([
            'organization_id' => $orgId,
            'conversation_id' => $conversation->id,
            'direction' => 'inbound',
            'sender' => 'lead',
            'body' => $input['body'],
            'external_message_id' => $externalId,
            'status' => 'delivered',
        ]);

        $conversation->update(['last_message_at' => now()]);

        // 5. Respect human takeover pause
        if ($conversation->ai_paused) {
            return [
                'deduplicated' => false,
                'conversation_id' => $conversation->id,
                'lead_id' => $lead->id,
                'deal_id' => $deal?->id,
                'ai_paused' => true,
            ];
        }

        // 6. Run Hybrid AI Qualifier
        $flow = SalesQualificationFlow::where('organization_id', $orgId)
            ->where('is_active', true)
            ->first()
            ?? SalesQualificationFlow::where('organization_id', $orgId)->firstOrFail();

        $recent = SalesMessage::where('organization_id', $orgId)
            ->where('conversation_id', $conversation->id)
            ->orderBy('created_at')
            ->get();

        $history = $recent->slice(0, max(0, $recent->count() - 1))
            ->filter(fn (SalesMessage $m): bool => in_array($m->sender, ['lead', 'ai'], true))
            ->map(fn (SalesMessage $m): array => [
                'role' => $m->sender === 'lead' ? 'lead' : 'assistant',
                'content' => $m->body,
            ])
            ->values()
            ->all();

        $result = $this->qualifier->evaluate(
            $flow,
            $history,
            $input['body'],
            is_array($conversation->extracted_data) ? $conversation->extracted_data : [],
            $conversation->ai_paused
        );

        $conversation->update([
            'extracted_data' => $result['extracted_fields'],
            'current_step' => $result['next_step'],
            'status' => $result['should_handoff'] ? 'qualified' : 'open',
            'last_message_at' => now(),
        ]);

        if (! empty($result['extracted_fields']['company']) && empty($lead->company_name)) {
            $lead->update(['company_name' => $result['extracted_fields']['company']]);
        }

        if ($deal) {
            $qualifyingStage = $stages->firstWhere('slug', 'qualifying');
            $qualifiedStage = $stages->firstWhere('slug', 'qualified');

            $nextStageId = $deal->stage_id;
            if ($result['should_handoff'] && $qualifiedStage) {
                $nextStageId = $qualifiedStage->id;
            } elseif ($qualifyingStage && $deal->stage_id === $firstStage?->id) {
                $nextStageId = $qualifyingStage->id;
            }

            $deal->update([
                'lead_score' => $result['lead_score'],
                'score_tier' => $result['score_tier'],
                'ai_summary' => $result['ai_summary'],
                'estimated_value' => $result['estimated_value'] > 0
                    ? $result['estimated_value']
                    : (int) ($deal->estimated_value ?? 0),
                'stage_id' => $nextStageId,
            ]);

            if ($result['should_handoff']) {
                $this->webhooks->dispatch($orgId, 'lead.qualified', [
                    'lead_id' => $lead->id,
                    'conversation_id' => $conversation->id,
                    'deal_id' => $deal->id,
                    'lead_score' => $result['lead_score'],
                    'score_tier' => $result['score_tier'],
                    'extracted_fields' => $result['extracted_fields'],
                    'ai_summary' => $result['ai_summary'],
                ]);
                $this->enrollMatchingDrips($orgId, 'deal_qualified', $lead->id, $conversation->id);
                $this->automation->evaluate($orgId, 'lead.qualified', [
                    'lead_id' => $lead->id,
                    'conversation_id' => $conversation->id,
                    'deal_id' => $deal->id,
                    'name' => $lead->name,
                    'phone' => $lead->phone,
                    'lead_score' => $result['lead_score'],
                    'score_tier' => $result['score_tier'],
                ]);
            }
        }

        // 7. Send AI reply via WhatsApp Cloud API if channel is WhatsApp
        $outboundExternalId = null;
        $deliveryStatus = 'sent';

        if ($channel === 'whatsapp' && $phone && ! app()->environment('testing')) {
            $sendRes = $this->whatsApp->sendTextForOrganization(
                $orgId,
                $phone,
                $result['reply_text'],
                $input['phone_number_id'] ?? null
            );
            $outboundExternalId = $sendRes['external_message_id'];
            $deliveryStatus = $sendRes['delivered'] ? 'sent' : 'failed';
        }

        SalesMessage::create([
            'organization_id' => $orgId,
            'conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'sender' => 'ai',
            'body' => $result['reply_text'],
            'external_message_id' => $outboundExternalId,
            'status' => $deliveryStatus,
        ]);

        return [
            'deduplicated' => false,
            'conversation_id' => $conversation->id,
            'lead_id' => $lead->id,
            'deal_id' => $deal?->id,
            'ai_reply' => $result['reply_text'],
            'lead_score' => $result['lead_score'],
            'score_tier' => $result['score_tier'],
            'should_handoff' => $result['should_handoff'],
        ];
    }

    private function enrollMatchingDrips(string $orgId, string $triggerEvent, string $leadId, string $conversationId): void
    {
        $sequences = SalesDripSequence::where('organization_id', $orgId)
            ->where('trigger_event', $triggerEvent)
            ->where('is_active', true)
            ->get();

        foreach ($sequences as $sequence) {
            $steps = is_array($sequence->steps) ? $sequence->steps : [];
            if (count($steps) === 0) {
                continue;
            }
            $firstDelay = max(1, (int) ($steps[0]['delay_minutes'] ?? 60));

            SalesDripEnrollment::firstOrCreate(
                [
                    'sequence_id' => $sequence->id,
                    'lead_id' => $leadId,
                ],
                [
                    'organization_id' => $orgId,
                    'conversation_id' => $conversationId,
                    'current_step_index' => 0,
                    'status' => 'active',
                    'next_run_at' => now()->addMinutes($firstDelay),
                ]
            );
        }
    }
}
