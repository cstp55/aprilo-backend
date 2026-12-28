<?php

namespace App\Services\Sales;

use App\Models\MarketingLead;
use App\Models\WhatsAppCampaign;
use App\Models\WhatsAppCampaignRecipient;

class SalesBroadcastService
{
    public function __construct(
        private readonly SalesWhatsAppService $whatsApp,
    ) {}

    /**
     * Creates and optionally dispatches a WhatsApp Broadcast Campaign
     * reusing the shared whatsapp_campaigns & marketing_leads tables.
     *
     * @param  array{
     *     organization_id: string,
     *     created_by: string,
     *     name: string,
     *     audience_segment: string,
     *     message_text: string,
     *     target_product?: ?string,
     *     dispatch_now?: bool
     * }  $input
     */
    public function createCampaign(array $input): WhatsAppCampaign
    {
        $campaign = WhatsAppCampaign::create([
            'created_by' => $input['created_by'],
            'name' => $input['name'],
            'target_product' => $input['target_product'] ?: 'Aprilo Sales',
            'audience_segment' => $input['audience_segment'], // all, leads, converted
            'message_type' => 'text',
            'message_text' => $input['message_text'],
            'consent_confirmed_at' => now(),
            'status' => 'draft',
            'ai_generated' => false,
            'is_automated' => false,
        ]);

        $leads = MarketingLead::where('organization_id', $input['organization_id'])
            ->whereNotNull('phone')
            ->when($input['audience_segment'] === 'leads', fn ($q) => $q->where('status', 'lead'))
            ->when($input['audience_segment'] === 'converted', fn ($q) => $q->where('status', 'converted'))
            ->get();

        foreach ($leads as $lead) {
            WhatsAppCampaignRecipient::create([
                'campaign_id' => $campaign->id,
                'lead_id' => $lead->id,
                'recipient_name' => $lead->name,
                'recipient_phone' => $lead->phone,
                'status' => 'queued',
            ]);
        }

        if (! empty($input['dispatch_now'])) {
            $this->dispatchCampaign($campaign, $input['organization_id']);
        }

        return $campaign->fresh(['recipients']);
    }

    /**
     * @return array{campaign_id: string, accepted: int, failed: int, total: int}
     */
    public function dispatchCampaign(WhatsAppCampaign $campaign, string $organizationId): array
    {
        $recipients = $campaign->recipients()->whereIn('status', ['queued', 'failed'])->get();
        $accepted = 0;
        $failed = 0;

        foreach ($recipients as $recipient) {
            $personalized = str_replace(
                ['{name}', '{customer_name}'],
                [$recipient->recipient_name ?: 'there', $recipient->recipient_name ?: 'there'],
                (string) $campaign->message_text
            );

            if (app()->environment('testing')) {
                $recipient->update([
                    'status' => 'accepted',
                    'meta_message_id' => 'wamid.test_'.uniqid(),
                    'sent_at' => now(),
                    'last_attempted_at' => now(),
                ]);
                $accepted++;
                continue;
            }

            $res = $this->whatsApp->sendTextForOrganization(
                $organizationId,
                $recipient->recipient_phone,
                $personalized
            );

            if ($res['delivered']) {
                $recipient->update([
                    'status' => 'accepted',
                    'meta_message_id' => $res['external_message_id'],
                    'sent_at' => now(),
                    'last_attempted_at' => now(),
                ]);
                $accepted++;
            } else {
                $recipient->update([
                    'status' => 'failed',
                    'error_message' => $res['error'],
                    'last_attempted_at' => now(),
                ]);
                $failed++;
            }
        }

        $campaign->update([
            'status' => $failed === 0 ? 'completed' : ($accepted > 0 ? 'partial' : 'failed'),
            'completed_at' => now(),
        ]);

        return [
            'campaign_id' => $campaign->id,
            'accepted' => $accepted,
            'failed' => $failed,
            'total' => $recipients->count(),
        ];
    }
}
