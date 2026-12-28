<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\SalesDeal;
use App\Models\Sales\SalesPipelineStage;
use App\Services\Sales\SalesBootstrapService;
use App\Services\Sales\SalesWebhookDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesPipelineController extends Controller
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
        private readonly SalesWebhookDispatcher $webhooks,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');
        $this->bootstrap->ensureDefaults($orgId);

        $stages = SalesPipelineStage::where('organization_id', $orgId)
            ->orderBy('position')
            ->with(['deals' => fn ($q) => $q->with(['lead', 'conversation'])->orderByDesc('updated_at')])
            ->get();

        return response()->json(['stages' => $stages]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $deal = SalesDeal::with('stage')->where('id', $id)->firstOrFail();
        abort_unless($deal->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        $validated = $request->validate([
            'stage_id' => ['sometimes', 'uuid'],
            'estimated_value' => ['sometimes', 'integer', 'min:0'],
            'title' => ['sometimes', 'string', 'max:180'],
        ]);

        $previousSlug = $deal->stage?->slug;

        if (! empty($validated['stage_id'])) {
            $stage = SalesPipelineStage::where('id', $validated['stage_id'])->firstOrFail();
            abort_unless($stage->organization_id === $orgId, 403, 'Stage does not belong to your organization.');
        }

        $deal->update($validated);
        $deal->load(['stage', 'lead']);

        if (! empty($validated['stage_id']) && $deal->stage?->slug !== $previousSlug) {
            if ($deal->stage?->slug === 'won' && $deal->lead) {
                $deal->lead->markAsConverted("Deal '{$deal->title}' moved to Won.");
            }
            $this->webhooks->dispatch($orgId, 'deal.stage_changed', [
                'deal_id' => $deal->id,
                'title' => $deal->title,
                'previous_stage' => $previousSlug,
                'new_stage' => $deal->stage?->slug,
                'estimated_value' => $deal->estimated_value,
                'lead_score' => $deal->lead_score,
            ]);
        }

        return response()->json(['deal' => $deal]);
    }
}
