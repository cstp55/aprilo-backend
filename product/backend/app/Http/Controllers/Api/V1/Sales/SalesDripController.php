<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\SalesDripSequence;
use App\Services\Sales\SalesBootstrapService;
use App\Services\Sales\SalesDripRunnerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesDripController extends Controller
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
        private readonly SalesDripRunnerService $runner,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');
        $this->bootstrap->ensureDefaults($orgId);

        $sequences = SalesDripSequence::where('organization_id', $orgId)
            ->withCount([
                'enrollments',
                'enrollments as active_enrollments_count' => fn ($q) => $q->where('status', 'active'),
                'enrollments as completed_enrollments_count' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->latest()
            ->get();

        return response()->json(['sequences' => $sequences]);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'vertical' => ['sometimes', 'in:b2b,ecommerce'],
            'trigger_event' => ['required', 'in:lead_created,lead_idle,deal_qualified'],
            'is_active' => ['sometimes', 'boolean'],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.delay_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
            'steps.*.channel' => ['sometimes', 'in:whatsapp,web'],
            'steps.*.message_template' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $sequence = SalesDripSequence::create([
            'organization_id' => $orgId,
            'name' => $validated['name'],
            'vertical' => $validated['vertical'] ?? 'b2b',
            'trigger_event' => $validated['trigger_event'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'steps' => $validated['steps'],
        ]);

        return response()->json(['sequence' => $sequence], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $sequence = SalesDripSequence::where('id', $id)->firstOrFail();
        abort_unless($sequence->organization_id === $orgId, 403, 'Forbidden cross-organization access.');

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'is_active' => ['sometimes', 'boolean'],
            'trigger_event' => ['sometimes', 'in:lead_created,lead_idle,deal_qualified'],
            'steps' => ['sometimes', 'array', 'min:1'],
        ]);

        $sequence->update($validated);

        return response()->json(['sequence' => $sequence->fresh()]);
    }

    public function runDue(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $result = $this->runner->runDue($orgId);

        return response()->json($result);
    }
}
