<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrInterview;
use App\Models\HrWorkflowCandidateState;
use App\Models\HrWorkflowDefinition;
use App\Models\HrWorkflowPlugin;
use App\Models\Organization;
use App\Services\Hr\WorkflowExecutionGraphService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkflowStudioController extends Controller
{
    public function __construct(
        private readonly WorkflowExecutionGraphService $graphService
    ) {}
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

        $items = collect($paginated->items());
        $rowMetrics = $this->graphService->getWorkflowRowMetrics($org->id, $items->pluck('id')->all());
        $enriched = $items->map(function (HrWorkflowDefinition $wf) use ($rowMetrics): array {
            $arr = $wf->toArray();
            $arr['live_metrics'] = $rowMetrics[$wf->id] ?? [
                'total_candidates' => 0,
                'done_count' => 0,
                'running_count' => 0,
                'pending_count' => 0,
                'stopped_count' => 0,
                'live_state' => 'idle',
            ];
            $arr['attached_plugins_json'] = is_array($wf->attached_plugins_json) && ! empty($wf->attached_plugins_json)
                ? $wf->attached_plugins_json
                : ['internal_db', 'public_web_ai'];

            return $arr;
        })->values()->all();

        $availablePlugins = $this->graphService->getAvailablePlugins($org->id);

        return response()->json([
            'data' => $enriched,
            'available_plugins' => $availablePlugins,
            'actor_can_manage_plugins' => $request->user()->isSuperAdmin() || $request->user()->role_slug === 'owner' || $request->user()->isHrAdmin(),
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

    public function graph(Request $request, HrWorkflowDefinition $workflow): JsonResponse
    {
        if ($workflow->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: workflow belongs to another organization.');
        }

        $executionId = $request->query('execution_id');

        return response()->json([
            'data' => $this->graphService->getGraphPayload($workflow, is_string($executionId) ? $executionId : null),
        ]);
    }

    public function sync(Request $request, HrWorkflowDefinition $workflow): JsonResponse
    {
        if ($workflow->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: workflow belongs to another organization.');
        }

        $validated = $request->validate([
            'force_sync' => ['nullable', 'boolean'],
        ]);

        $result = $this->graphService->syncCandidates(
            $workflow,
            $request->user(),
            (bool) ($validated['force_sync'] ?? false)
        );

        return response()->json([
            'sync' => $result,
            'data' => $this->graphService->getGraphPayload($workflow->fresh(), $result['execution_id']),
        ]);
    }

    public function updatePlugins(Request $request, HrWorkflowDefinition $workflow): JsonResponse
    {
        if ($workflow->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: workflow belongs to another organization.');
        }

        $validated = $request->validate([
            'plugin_keys' => ['required', 'array', 'min:1'],
            'plugin_keys.*' => ['required', 'string', 'max:64'],
        ]);

        $validKeys = $this->graphService->getAvailablePlugins($workflow->organization_id)
            ->pluck('plugin_key')
            ->all();

        $selected = array_values(array_unique(array_intersect($validated['plugin_keys'], $validKeys)));
        if (empty($selected)) {
            $selected = ['internal_db'];
        }

        $workflow->update([
            'attached_plugins_json' => $selected,
            'version' => $workflow->version + 1,
        ]);

        return response()->json([
            'message' => 'Workflow connector plugins updated.',
            'data' => $this->graphService->getGraphPayload($workflow->fresh()),
        ]);
    }

    public function transitionCandidate(
        Request $request,
        HrWorkflowDefinition $workflow,
        HrWorkflowCandidateState $candidateState
    ): JsonResponse {
        if ($workflow->organization_id !== $request->user()->organization_id
            || $candidateState->organization_id !== $request->user()->organization_id
            || $candidateState->workflow_definition_id !== $workflow->id) {
            abort(403, 'Forbidden: candidate state belongs to another workflow or organization.');
        }

        $validated = $request->validate([
            'action' => [
                'required',
                'in:shortlist_and_email,mark_no_reply_call,send_follow_up,move_to_interview,schedule_interview_round,interview_pass,interview_reject,offer_release,offer_hold,offer_accept,reopen_to_approval,resume_offer',
            ],
            'note' => ['nullable', 'string', 'max:500'],
            'round_type' => ['nullable', Rule::in(array_keys(HrInterview::ROUND_TYPES))],
            'round_name' => ['nullable', 'string', 'max:100'],
            'scheduled_at' => ['nullable', 'date'],
            'meeting_link' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:255'],
            'interviewer_ids' => ['nullable', 'array'],
            'interviewer_ids.*' => ['uuid', Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id)],
        ]);

        $updated = $this->graphService->transitionCandidate(
            $candidateState,
            $validated['action'],
            $request->user(),
            $validated
        );

        return response()->json([
            'candidate' => $updated,
            'data' => $this->graphService->getGraphPayload($workflow->fresh(), $updated->execution_id),
        ]);
    }

    public function listPlugins(Request $request): JsonResponse
    {
        $plugins = $this->graphService->getAvailablePlugins($request->user()->organization_id);

        return response()->json(['data' => $plugins]);
    }

    public function storePlugin(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isSuperAdmin() && $user->role_slug !== 'owner' && ! $user->isHrAdmin()) {
            abort(403, 'Only SuperAdmin or Organization Admin can register workflow plugins.');
        }

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'plugin_key' => ['nullable', 'string', 'max:64'],
            'category' => ['required', 'in:sourcing,enrichment,outreach,assessment,custom'],
            'provider_type' => ['required', 'in:internal_db,public_web,job_portal,api,webhook'],
            'description' => ['nullable', 'string', 'max:500'],
            'endpoint_url' => ['nullable', 'url', 'max:255'],
            'is_global' => ['nullable', 'boolean'],
        ]);

        $rawKey = (string) (($validated['plugin_key'] ?? '') !== '' ? $validated['plugin_key'] : $validated['display_name']);
        $key = Str::slug($rawKey, '_');
        if ($key === '') {
            $key = 'plugin_' . Str::lower(Str::random(6));
        }

        $orgId = ($user->isSuperAdmin() && (bool) ($validated['is_global'] ?? true))
            ? null
            : $user->organization_id;

        $plugin = HrWorkflowPlugin::query()->updateOrCreate(
            ['organization_id' => $orgId, 'plugin_key' => $key],
            [
                'display_name' => trim($validated['display_name']),
                'category' => $validated['category'],
                'provider_type' => $validated['provider_type'],
                'description' => $validated['description'] ?? null,
                'endpoint_url' => $validated['endpoint_url'] ?? null,
                'is_active' => true,
                'is_system' => false,
                'created_by' => $user->id,
            ]
        );

        return response()->json([
            'message' => "Plugin '{$plugin->display_name}' registered and available in all workflow canvases.",
            'data' => $plugin,
            'available_plugins' => $this->graphService->getAvailablePlugins($user->organization_id),
        ], 201);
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
