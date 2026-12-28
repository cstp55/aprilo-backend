<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\SalesConversation;
use App\Models\Sales\SalesMessage;
use App\Services\Sales\SalesBootstrapService;
use App\Services\Sales\SalesWhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesInboxController extends Controller
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
        private readonly SalesWhatsAppService $whatsApp,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');
        $this->bootstrap->ensureDefaults($orgId);

        $channel = $request->query('channel');
        $tier = strtolower((string) $request->query('tier', ''));
        $search = trim((string) $request->query('q', ''));

        $conversations = SalesConversation::with([
            'lead',
            'deal.stage',
            'messages' => fn ($q) => $q->latest()->limit(1),
        ])
            ->where('organization_id', $orgId)
            ->when($channel && $channel !== 'ALL', fn ($q) => $q->where('channel', strtolower($channel)))
            ->when($tier && $tier !== 'all', fn ($q) => $q->whereHas('deal', fn ($dq) => $dq->where('score_tier', $tier)))
            ->when($search !== '', fn ($q) => $q->whereHas('lead', function ($lq) use ($search): void {
                $lq->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%");
            }))
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get();

        return response()->json(['conversations' => $conversations]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $conversation = SalesConversation::with(['lead', 'deal.stage', 'messages'])
            ->where('id', $id)
            ->firstOrFail();

        abort_unless($conversation->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        return response()->json(['conversation' => $conversation]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $conversation = SalesConversation::where('id', $id)->firstOrFail();
        abort_unless($conversation->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        $validated = $request->validate([
            'ai_paused' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:open,qualified,handoff,closed'],
            'assigned_user_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        $conversation->update($validated);

        return response()->json([
            'conversation' => $conversation->fresh(['lead', 'deal.stage']),
        ]);
    }

    public function reply(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $conversation = SalesConversation::with('lead')->where('id', $id)->firstOrFail();
        abort_unless($conversation->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
        ]);

        // Human takeover automatically pauses AI automation
        $conversation->update([
            'ai_paused' => true,
            'status' => 'handoff',
            'assigned_user_id' => $request->user()->id,
            'last_message_at' => now(),
        ]);

        $externalId = null;
        $deliveryStatus = 'sent';

        if ($conversation->channel === 'whatsapp' && $conversation->lead?->phone && ! app()->environment('testing')) {
            $res = $this->whatsApp->sendTextForOrganization(
                $orgId,
                $conversation->lead->phone,
                $validated['body']
            );
            $externalId = $res['external_message_id'];
            $deliveryStatus = $res['delivered'] ? 'sent' : 'failed';
        }

        $message = SalesMessage::create([
            'organization_id' => $orgId,
            'conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'sender' => 'rep',
            'sender_user_id' => $request->user()->id,
            'body' => $validated['body'],
            'external_message_id' => $externalId,
            'status' => $deliveryStatus,
        ]);

        return response()->json([
            'message' => $message,
            'ai_paused' => true,
        ], 201);
    }
}
