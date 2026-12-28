<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\MarketingLead;
use App\Models\WhatsAppCampaign;
use App\Services\Sales\SalesBroadcastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesCampaignController extends Controller
{
    public function __construct(
        private readonly SalesBroadcastService $broadcasts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $orgUserIds = $request->user()->organization?->users()->pluck('id') ?? collect([$request->user()->id]);
        $campaigns = WhatsAppCampaign::withCount([
            'recipients',
            'recipients as accepted_count' => fn ($q) => $q->where('status', 'accepted'),
            'recipients as failed_count' => fn ($q) => $q->where('status', 'failed'),
        ])
            ->whereIn('created_by', $orgUserIds)
            ->latest()
            ->limit(30)
            ->get();

        $audienceCounts = [
            'all' => MarketingLead::where('organization_id', $orgId)->whereNotNull('phone')->count(),
            'leads' => MarketingLead::where('organization_id', $orgId)->where('status', 'lead')->whereNotNull('phone')->count(),
            'converted' => MarketingLead::where('organization_id', $orgId)->where('status', 'converted')->whereNotNull('phone')->count(),
        ];

        return response()->json([
            'campaigns' => $campaigns,
            'audience_counts' => $audienceCounts,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'audience_segment' => ['required', 'in:all,leads,converted'],
            'message_text' => ['required', 'string', 'min:5', 'max:2000'],
            'target_product' => ['nullable', 'string', 'max:100'],
            'dispatch_now' => ['sometimes', 'boolean'],
        ]);

        $campaign = $this->broadcasts->createCampaign([
            'organization_id' => $orgId,
            'created_by' => $request->user()->id,
            'name' => $validated['name'],
            'audience_segment' => $validated['audience_segment'],
            'message_text' => $validated['message_text'],
            'target_product' => $validated['target_product'] ?? 'Aprilo Sales',
            'dispatch_now' => (bool) ($validated['dispatch_now'] ?? false),
        ]);

        return response()->json(['campaign' => $campaign], 201);
    }

    public function dispatch(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $orgUserIds = $request->user()->organization?->users()->pluck('id') ?? collect([$request->user()->id]);

        $campaign = WhatsAppCampaign::where('id', $id)->firstOrFail();
        abort_unless($orgUserIds->contains($campaign->created_by), 403, 'Forbidden cross-organization access.');

        $result = $this->broadcasts->dispatchCampaign($campaign, $orgId);

        return response()->json($result);
    }
}
