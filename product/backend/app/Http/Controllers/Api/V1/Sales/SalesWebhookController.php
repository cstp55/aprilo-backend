<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\SalesChannel;
use App\Services\Sales\SalesInboundService;
use App\Services\Sales\SalesWhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

class SalesWebhookController extends Controller
{
    public function __construct(
        private readonly SalesWhatsAppService $whatsApp,
        private readonly SalesInboundService $inbound,
    ) {}

    public function verifyWhatsApp(Request $request, string $organizationId): Response
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        if ($mode !== 'subscribe' || ! $token || ! $challenge) {
            return response('Missing verification parameters', 400);
        }

        $channel = SalesChannel::where('organization_id', $organizationId)
            ->where('type', 'whatsapp')
            ->where('is_active', true)
            ->where('verify_token', $token)
            ->first();

        if (! $channel) {
            return response('Invalid verify token', 403);
        }

        return response((string) $challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function handleWhatsApp(Request $request, string $organizationId): JsonResponse
    {
        $channel = SalesChannel::where('organization_id', $organizationId)
            ->where('type', 'whatsapp')
            ->where('is_active', true)
            ->first();

        if (! $channel) {
            return response()->json(['error' => 'WhatsApp channel not configured'], 404);
        }

        $rawBody = $request->getContent();
        $appSecret = $channel->app_secret_encrypted
            ? Crypt::decryptString($channel->app_secret_encrypted)
            : (string) config('services.whatsapp.app_secret', '');

        if ($appSecret !== '' && ! $this->whatsApp->verifyMetaSignature($rawBody, $request->header('X-Hub-Signature-256'), $appSecret)) {
            return response()->json(['error' => 'Invalid Meta webhook signature'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid JSON payload'], 400);
        }

        $messages = $this->whatsApp->parseWebhookPayload($payload);
        $processed = 0;

        foreach ($messages as $msg) {
            $res = $this->inbound->process([
                'organization_id' => $organizationId,
                'channel' => 'whatsapp',
                'external_message_id' => $msg['external_message_id'],
                'phone' => $msg['from_phone'],
                'sender_name' => $msg['sender_name'],
                'body' => $msg['body'],
                'phone_number_id' => $msg['phone_number_id'],
            ]);
            if (empty($res['deduplicated'])) {
                $processed++;
            }
        }

        return response()->json(['received' => count($messages), 'processed' => $processed], 200);
    }

    /**
     * Generic authenticated inbound lead ingestion for Shopify, Magento 2, or B2B forms.
     */
    public function handleInboundLead(Request $request, string $organizationId): JsonResponse
    {
        $apiKey = $request->header('X-Aprilo-Key');
        if (! $apiKey) {
            return response()->json(['error' => 'Missing X-Aprilo-Key header'], 401);
        }

        $channel = SalesChannel::where('organization_id', $organizationId)
            ->where('inbound_webhook_key', $apiKey)
            ->where('is_active', true)
            ->first();

        if (! $channel) {
            return response()->json(['error' => 'Invalid organization or API key'], 403);
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'message' => ['nullable', 'string', 'max:2000'],
            'external_message_id' => ['nullable', 'string', 'max:160'],
        ]);

        if (empty($validated['phone']) && empty($validated['email'])) {
            return response()->json(['error' => 'Provide at least phone or email.'], 422);
        }

        $res = $this->inbound->process([
            'organization_id' => $organizationId,
            'channel' => ! empty($validated['phone']) ? 'whatsapp' : 'webhook',
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'sender_name' => $validated['name'] ?? null,
            'body' => $validated['message'] ?? 'New inbound inquiry',
            'external_message_id' => $validated['external_message_id'] ?? null,
        ]);

        return response()->json(['accepted' => true, ...$res], 202);
    }

    /**
     * Phase 2: Meta Lead Ads instant lead sync endpoint.
     */
    public function handleMetaLeadAd(Request $request, string $organizationId): JsonResponse
    {
        $apiKey = $request->header('X-Aprilo-Key');
        $channel = SalesChannel::where('organization_id', $organizationId)
            ->where('inbound_webhook_key', $apiKey)
            ->where('is_active', true)
            ->first();

        if (! $channel) {
            return response()->json(['error' => 'Unauthorized Meta Lead Ads webhook'], 403);
        }

        $validated = $request->validate([
            'leadgen_id' => ['required', 'string', 'max:120'],
            'full_name' => ['nullable', 'string', 'max:120'],
            'phone_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'campaign_name' => ['nullable', 'string', 'max:160'],
            'ad_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $res = $this->inbound->process([
            'organization_id' => $organizationId,
            'channel' => 'meta_lead_ad',
            'external_message_id' => 'meta_lead_'.$validated['leadgen_id'],
            'phone' => $validated['phone_number'] ?? null,
            'email' => $validated['email'] ?? null,
            'sender_name' => $validated['full_name'] ?? 'Meta Ad Lead',
            'body' => $validated['ad_note']
                ?? ('Submitted Meta Lead Ad form'.(! empty($validated['campaign_name']) ? ' for '.$validated['campaign_name'] : '')),
        ]);

        return response()->json(['synced' => true, ...$res], 201);
    }

    /**
     * Public embeddable Web Chat Widget endpoint.
     */
    public function handleWidgetMessage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'widget_key' => ['required', 'string', 'min:8'],
            'visitor_session_id' => ['required', 'string', 'min:4', 'max:80'],
            'visitor_name' => ['nullable', 'string', 'max:80'],
            'visitor_email' => ['nullable', 'email'],
            'visitor_phone' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $channel = SalesChannel::where('widget_public_key', $validated['widget_key'])
            ->where('type', 'web')
            ->where('is_active', true)
            ->first();

        if (! $channel) {
            return response()->json(['error' => 'Invalid or inactive widget key.'], 403);
        }

        $res = $this->inbound->process([
            'organization_id' => $channel->organization_id,
            'channel' => 'web',
            'email' => $validated['visitor_email'] ?? ($validated['visitor_session_id'].'@web.aprilo.local'),
            'phone' => $validated['visitor_phone'] ?? null,
            'sender_name' => $validated['visitor_name'] ?? 'Website Visitor',
            'body' => $validated['message'],
        ]);

        return response()->json([
            'conversation_id' => $res['conversation_id'] ?? null,
            'reply' => $res['ai_reply'] ?? 'A specialist will follow up with you shortly.',
            'score_tier' => $res['score_tier'] ?? 'cold',
        ]);
    }
}
