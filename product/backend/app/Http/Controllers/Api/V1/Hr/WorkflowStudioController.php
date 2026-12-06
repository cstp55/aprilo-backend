<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrWorkflowDefinition;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkflowStudioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $org = $request->user()->organization;
        $this->ensureStarterWorkflows($org, $request->user()->id);

        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));
        $status = trim((string) $request->query('status', ''));
        $perPage = max(5, min(50, (int) $request->query('per_page', 12)));

        $query = HrWorkflowDefinition::query()
            ->withCount('executions')
            ->where('organization_id', $org->id);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('trigger_event', 'like', "%{$search}%");
            });
        }

        if ($category !== '' && $category !== 'all') {
            $query->where('category', $category);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'draft') {
            $query->where('is_active', false);
        }

        $paginated = $query->orderByDesc('is_active')->latest()->paginate($perPage);

        // Aggregated counts for big-data scale (100+ workflows)
        $byCategory = HrWorkflowDefinition::query()
            ->where('organization_id', $org->id)
            ->selectRaw('category, COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count')
            ->groupBy('category')
            ->get();

        $totalAll = (int) $byCategory->sum('total');
        $activeAll = (int) $byCategory->sum('active_count');

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'summary' => [
                'total' => $totalAll,
                'active' => $activeAll,
                'draft' => max(0, $totalAll - $activeAll),
                'by_category' => $byCategory,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:recruitment,onboarding,approval,offboarding'],
            'description' => ['nullable', 'string', 'max:1000'],
            'trigger_event' => ['nullable', 'string', 'max:64'],
            'is_active' => ['nullable', 'boolean'],
            'steps_json' => ['required', 'array', 'min:1'],
            'steps_json.*.title' => ['required', 'string', 'max:120'],
            'steps_json.*.step_type' => ['required', 'in:ai_extract,hr_approval,source_connectors,ai_match,candidate_outreach,interview_round,offer_approval,onboarding_kyc,custom'],
            'steps_json.*.owner_type' => ['required', 'in:ai_agent,hr_admin,hiring_manager,candidate'],
            'steps_json.*.requires_approval' => ['nullable', 'boolean'],
        ]);

        $steps = collect($validated['steps_json'])->values()->map(function (array $step, int $idx): array {
            return [
                'order' => $idx + 1,
                'key' => $step['key'] ?? ('step_' . ($idx + 1) . '_' . $step['step_type']),
                'title' => trim($step['title']),
                'step_type' => $step['step_type'],
                'owner_type' => $step['owner_type'],
                'requires_approval' => (bool) ($step['requires_approval'] ?? false),
            ];
        })->all();

        $workflow = HrWorkflowDefinition::query()->create([
            'organization_id' => $request->user()->organization_id,
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'description' => $validated['description'] ?? null,
            'trigger_event' => $validated['trigger_event'] ?? ($validated['category'] === 'recruitment' ? 'requirement_created' : 'employee_joined'),
            'conditions_json' => [],
            'actions_json' => array_map(fn ($s) => ['type' => $s['step_type'], 'title' => $s['title']], $steps),
            'steps_json' => $steps,
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'version' => 1,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $workflow], 201);
    }

    public function update(Request $request, HrWorkflowDefinition $workflow): JsonResponse
    {
        if ($workflow->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: workflow belongs to another organization.');
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'category' => ['sometimes', 'in:recruitment,onboarding,approval,offboarding'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'steps_json' => ['sometimes', 'array', 'min:1'],
            'steps_json.*.title' => ['required_with:steps_json', 'string', 'max:120'],
            'steps_json.*.step_type' => ['required_with:steps_json', 'in:ai_extract,hr_approval,source_connectors,ai_match,candidate_outreach,interview_round,offer_approval,onboarding_kyc,custom'],
            'steps_json.*.owner_type' => ['required_with:steps_json', 'in:ai_agent,hr_admin,hiring_manager,candidate'],
            'steps_json.*.requires_approval' => ['nullable', 'boolean'],
        ]);

        if (isset($validated['steps_json'])) {
            $steps = collect($validated['steps_json'])->values()->map(function (array $step, int $idx): array {
                return [
                    'order' => $idx + 1,
                    'key' => $step['key'] ?? ('step_' . ($idx + 1) . '_' . $step['step_type']),
                    'title' => trim($step['title']),
                    'step_type' => $step['step_type'],
                    'owner_type' => $step['owner_type'],
                    'requires_approval' => (bool) ($step['requires_approval'] ?? false),
                ];
            })->all();
            $validated['steps_json'] = $steps;
            $validated['actions_json'] = array_map(fn ($s) => ['type' => $s['step_type'], 'title' => $s['title']], $steps);
            $validated['version'] = $workflow->version + 1;
        }

        $workflow->update($validated);

        return response()->json(['data' => $workflow->fresh()]);
    }

    private function ensureStarterWorkflows(Organization $org, string $userId): void
    {
        $hasStepWorkflows = HrWorkflowDefinition::query()
            ->where('organization_id', $org->id)
            ->whereNotNull('steps_json')
            ->exists();

        if ($hasStepWorkflows) {
            return;
        }

        $starters = [
            [
                'name' => 'Autonomous Engineering Hiring Pipeline',
                'category' => 'recruitment',
                'description' => 'End-to-end technical hiring workflow with AI requirement extraction, mandatory HR approval gate, multi-source discovery, explainable matching, and technical panel review.',
                'trigger_event' => 'requirement_created',
                'is_active' => true,
                'steps_json' => [
                    ['order' => 1, 'key' => 'step_1_ai_extract', 'title' => 'AI Requirement Extraction & Clarifications', 'step_type' => 'ai_extract', 'owner_type' => 'ai_agent', 'requires_approval' => false],
                    ['order' => 2, 'key' => 'step_2_hr_approval', 'title' => 'HR Skills & Budget Approval Gate', 'step_type' => 'hr_approval', 'owner_type' => 'hr_admin', 'requires_approval' => true],
                    ['order' => 3, 'key' => 'step_3_source', 'title' => 'Multi-Source Candidate Discovery', 'step_type' => 'source_connectors', 'owner_type' => 'ai_agent', 'requires_approval' => false],
                    ['order' => 4, 'key' => 'step_4_match', 'title' => 'Deduplication & Explainable Skill Matching', 'step_type' => 'ai_match', 'owner_type' => 'ai_agent', 'requires_approval' => false],
                    ['order' => 5, 'key' => 'step_5_interview', 'title' => 'Technical & System Design Interviews', 'step_type' => 'interview_round', 'owner_type' => 'hiring_manager', 'requires_approval' => false],
                    ['order' => 6, 'key' => 'step_6_offer', 'title' => 'Offer Approval & Digital Acceptance', 'step_type' => 'offer_approval', 'owner_type' => 'hr_admin', 'requires_approval' => true],
                ],
            ],
            [
                'name' => 'Fast-Track Lateral & Consultancy Hiring',
                'category' => 'recruitment',
                'description' => 'Streamlined 4-step pipeline for urgent client requisitions and pre-vetted internal talent pool hires.',
                'trigger_event' => 'requirement_created',
                'is_active' => true,
                'steps_json' => [
                    ['order' => 1, 'key' => 'step_1_hr_approval', 'title' => 'Requisition Sign-off', 'step_type' => 'hr_approval', 'owner_type' => 'hr_admin', 'requires_approval' => true],
                    ['order' => 2, 'key' => 'step_2_source', 'title' => 'Internal & Partner Sourcing Run', 'step_type' => 'source_connectors', 'owner_type' => 'ai_agent', 'requires_approval' => false],
                    ['order' => 3, 'key' => 'step_3_interview', 'title' => 'Hiring Manager Panel Round', 'step_type' => 'interview_round', 'owner_type' => 'hiring_manager', 'requires_approval' => false],
                    ['order' => 4, 'key' => 'step_4_offer', 'title' => 'Offer Release', 'step_type' => 'offer_approval', 'owner_type' => 'hr_admin', 'requires_approval' => true],
                ],
            ],
            [
                'name' => 'Verified Employee Onboarding & eKYC',
                'category' => 'onboarding',
                'description' => 'Mandatory backend-verified onboarding pipeline enforcing PAN/Aadhaar eKYC review, document upload, and IT asset provisioning.',
                'trigger_event' => 'offer_accepted',
                'is_active' => true,
                'steps_json' => [
                    ['order' => 1, 'key' => 'step_1_kyc', 'title' => 'PAN & Aadhaar eKYC Submission', 'step_type' => 'onboarding_kyc', 'owner_type' => 'candidate', 'requires_approval' => true],
                    ['order' => 2, 'key' => 'step_2_review', 'title' => 'HR Compliance Verification', 'step_type' => 'hr_approval', 'owner_type' => 'hr_admin', 'requires_approval' => true],
                    ['order' => 3, 'key' => 'step_3_idcard', 'title' => 'Employee ID Card & Orientation', 'step_type' => 'custom', 'owner_type' => 'hr_admin', 'requires_approval' => false],
                ],
            ],
        ];

        foreach ($starters as $def) {
            HrWorkflowDefinition::query()->create([
                'organization_id' => $org->id,
                'name' => $def['name'],
                'category' => $def['category'],
                'description' => $def['description'],
                'trigger_event' => $def['trigger_event'],
                'conditions_json' => [],
                'actions_json' => array_map(fn ($s) => ['type' => $s['step_type'], 'title' => $s['title']], $def['steps_json']),
                'steps_json' => $def['steps_json'],
                'is_active' => $def['is_active'],
                'version' => 1,
                'created_by' => $userId,
            ]);
        }
    }
}
