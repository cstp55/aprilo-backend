<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\SalesChannel;
use App\Models\Sales\SalesWebhookEndpoint;
use App\Services\Sales\SalesBootstrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class SalesChannelController extends Controller
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');
        $this->bootstrap->ensureDefaults($orgId);

        $channels = SalesChannel::where('organization_id', $orgId)->get();
        $webhooks = SalesWebhookEndpoint::where('organization_id', $orgId)->latest()->get();

        return response()->json([
            'organization_id' => $orgId,
            'channels' => $channels,
            'webhooks' => $webhooks,
        ]);
    }

    public function saveWhatsApp(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $validated = $request->validate([
            'label' => ['sometimes', 'string', 'max:120'],
            'phone_number_id' => ['required', 'string', 'min:4', 'max:120'],
            'waba_id' => ['required', 'string', 'min:4', 'max:120'],
            'access_token' => ['nullable', 'string', 'min:10'],
            'app_secret' => ['nullable', 'string', 'min:6'],
            'verify_token' => ['nullable', 'string', 'min:6', 'max:120'],
        ]);

        $existing = SalesChannel::where('organization_id', $orgId)
            ->where('type', 'whatsapp')
            ->first();

        if (! $existing && empty($validated['access_token'])) {
            return response()->json(['message' => 'WhatsApp Cloud API access_token is required.'], 422);
        }

        $verifyToken = $validated['verify_token']
            ?? $existing?->verify_token
            ?? 'aprilo_verify_'.Str::lower(Str::random(20));

        $data = [
            'label' => $validated['label'] ?? 'WhatsApp Cloud API',
            'phone_number_id' => $validated['phone_number_id'],
            'waba_id' => $validated['waba_id'],
            'verify_token' => $verifyToken,
            'is_active' => true,
        ];

        if (! empty($validated['access_token'])) {
            $data['access_token_encrypted'] = Crypt::encryptString($validated['access_token']);
        }
        if (! empty($validated['app_secret'])) {
            $data['app_secret_encrypted'] = Crypt::encryptString($validated['app_secret']);
        }

        if ($existing) {
            $existing->update($data);
            return response()->json(['channel' => $existing->fresh()]);
        }

        $channel = SalesChannel::create([
            'organization_id' => $orgId,
            'type' => 'whatsapp',
            ...$data,
        ]);

        return response()->json(['channel' => $channel], 201);
    }

    public function storeWebhook(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $validated = $request->validate([
            'url' => ['required', 'url', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['in:lead.created,lead.qualified,deal.stage_changed'],
        ]);

        $endpoint = SalesWebhookEndpoint::create([
            'organization_id' => $orgId,
            'url' => $validated['url'],
            'events' => $validated['events'],
            'secret' => 'whsec_'.Str::lower(Str::random(32)),
            'is_active' => true,
        ]);

        return response()->json(['webhook' => $endpoint], 201);
    }
}
