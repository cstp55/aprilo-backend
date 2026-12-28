<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\SalesAutomationRule;
use App\Services\Sales\SalesBootstrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesWorkflowController extends Controller
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');
        $this->bootstrap->ensureDefaults($orgId);

        $rules = SalesAutomationRule::where('organization_id', $orgId)
            ->latest()
            ->get();

        return response()->json(['rules' => $rules]);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'trigger_event' => ['required', 'in:lead.created,lead.qualified,cart.abandoned,order.placed,deal.stage_changed'],
            'conditions' => ['nullable', 'array'],
            'actions' => ['required', 'array', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $rule = SalesAutomationRule::create([
            'organization_id' => $orgId,
            'name' => $validated['name'],
            'trigger_event' => $validated['trigger_event'],
            'conditions' => $validated['conditions'] ?? [],
            'actions' => $validated['actions'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return response()->json(['rule' => $rule], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $rule = SalesAutomationRule::where('id', $id)->firstOrFail();
        abort_unless($rule->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'trigger_event' => ['sometimes', 'in:lead.created,lead.qualified,cart.abandoned,order.placed,deal.stage_changed'],
            'conditions' => ['sometimes', 'array'],
            'actions' => ['sometimes', 'array', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $rule->update($validated);

        return response()->json(['rule' => $rule->fresh()]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $rule = SalesAutomationRule::where('id', $id)->firstOrFail();
        abort_unless($rule->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        $rule->delete();

        return response()->json(['deleted' => true]);
    }
}
