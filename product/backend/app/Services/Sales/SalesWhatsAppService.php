<?php

namespace App\Services\Sales;

use App\Models\Sales\SalesChannel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class SalesWhatsAppService
{
    public function verifyMetaSignature(string $rawBody, ?string $signatureHeader, string $appSecret): bool
    {
        if (! $signatureHeader || $appSecret === '' || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $received = substr($signatureHeader, 7);
        $expected = hash_hmac('sha256', $rawBody, $appSecret);

        return hash_equals($expected, $received);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    public function parseWebhookPayload(array $payload): array
    {
        $messages = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
                if (! $phoneNumberId || empty($value['messages'])) {
                    continue;
                }

                $contacts = [];
                foreach ($value['contacts'] ?? [] as $c) {
                    if (! empty($c['wa_id']) && ! empty($c['profile']['name'])) {
                        $contacts[$c['wa_id']] = $c['profile']['name'];
                    }
                }

                foreach ($value['messages'] as $msg) {
                    $body = $msg['text']['body']
                        ?? $msg['button']['text']
                        ?? $msg['interactive']['button_reply']['title']
                        ?? $msg['interactive']['list_reply']['title']
                        ?? null;

                    if (empty($msg['id']) || empty($msg['from']) || ! is_string($body)) {
                        continue;
                    }

                    $messages[] = [
                        'phone_number_id' => (string) $phoneNumberId,
                        'external_message_id' => (string) $msg['id'],
                        'from_phone' => (string) $msg['from'],
                        'sender_name' => $contacts[$msg['from']] ?? null,
                        'body' => trim($body),
                    ];
                }
            }
        }

        return $messages;
    }

    /**
     * Sends a text message using the organization's encrypted WhatsApp Cloud API credentials
     * (falling back to global services.whatsapp config if not overridden per-org).
     *
     * @return array{delivered: bool, external_message_id: ?string, error: ?string}
     */
    public function sendTextForOrganization(string $organizationId, string $toPhone, string $body, ?string $phoneNumberId = null): array
    {
        $channel = SalesChannel::where('organization_id', $organizationId)
            ->where('type', 'whatsapp')
            ->where('is_active', true)
            ->when($phoneNumberId, fn ($q) => $q->where('phone_number_id', $phoneNumberId))
            ->first();

        $resolvedPhoneId = $channel?->phone_number_id ?: config('services.whatsapp.phone_number_id');
        $resolvedToken = $channel?->access_token_encrypted
            ? Crypt::decryptString($channel->access_token_encrypted)
            : config('services.whatsapp.access_token');

        if (! $resolvedPhoneId || ! $resolvedToken) {
            return [
                'delivered' => false,
                'external_message_id' => null,
                'error' => 'WhatsApp Cloud API credentials not configured.',
            ];
        }

        $apiVersion = config('services.whatsapp.api_version', 'v25.0');
        try {
            $response = Http::withToken($resolvedToken)
                ->timeout(10)
                ->post("https://graph.facebook.com/{$apiVersion}/{$resolvedPhoneId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $toPhone,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => false,
                        'body' => $body,
                    ],
                ]);

            if (! $response->successful()) {
                return [
                    'delivered' => false,
                    'external_message_id' => null,
                    'error' => 'Meta API '.$response->status().': '.($response->json('error.message') ?: $response->body()),
                ];
            }

            return [
                'delivered' => true,
                'external_message_id' => $response->json('messages.0.id'),
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'delivered' => false,
                'external_message_id' => null,
                'error' => $e->getMessage(),
            ];
        }
    }
}
