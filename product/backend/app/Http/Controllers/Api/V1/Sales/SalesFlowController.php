<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\SalesQualificationFlow;
use App\Services\Sales\SalesBootstrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesFlowController extends Controller
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');
        $this->bootstrap->ensureDefaults($orgId);

        $flows = SalesQualificationFlow::where('organization_id', $orgId)
            ->orderBy('created_at')
            ->get();

        return response()->json(['flows' => $flows]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $flow = SalesQualificationFlow::where('id', $id)->firstOrFail();
        abort_unless($flow->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'is_active' => ['sometimes', 'boolean'],
            'system_prompt' => ['sometimes', 'string', 'min:10'],
            'greeting_text' => ['sometimes', 'string', 'min:2'],
            'handoff_message' => ['sometimes', 'string', 'min:2'],
            'hot_threshold' => ['sometimes', 'integer', 'min:10', 'max:100'],
            'warm_threshold' => ['sometimes', 'integer', 'min:5', 'max:95'],
            'required_fields' => ['sometimes', 'array'],
        ]);

        if (($validated['is_active'] ?? false) === true) {
            SalesQualificationFlow::where('organization_id', $orgId)
                ->where('id', '!=', $flow->id)
                ->update(['is_active' => false]);
        }

        $flow->update($validated);

        return response()->json(['flow' => $flow->fresh()]);
    }
}
