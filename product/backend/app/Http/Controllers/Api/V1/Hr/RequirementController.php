<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrHiringRequirement;
use App\Models\HrSourcingResult;
use App\Services\Hr\RequirementAnalystService;
use App\Services\Hr\RequirementWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RequirementController extends Controller
{
    public function __construct(
        private readonly RequirementAnalystService $analyst,
        private readonly RequirementWorkflowService $workflow
    ) {}

    public function analyze(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:8', 'max:2000'],
        ]);

        $user = $request->user();
        $result = $this->analyst->analyze($user->organization, $validated['prompt'], $user);

        return response()->json([
            'data' => $result,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $perPage = max(5, min(50, (int) $request->query('per_page', 15)));

        $query = HrHiringRequirement::query()
            ->with(['skills', 'workflowDefinition:id,name,category', 'creator:id,name', 'approver:id,name'])
            ->withCount([
                'sourcingRuns',
                'sourcingResults as unique_candidates_count' => fn ($q) => $q->where('is_duplicate', false),
                'sourcingResults as selected_candidates_count' => fn ($q) => $q->where('is_duplicate', false)->whereIn('hr_selection_status', ['selected', 'shortlisted', 'promoted_to_ats']),
            ])
            ->where('organization_id', $orgId);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('requirement_code', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $paginated = $query->latest()->paginate($perPage);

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
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'raw_prompt' => ['nullable', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:255'],
            'role_family' => ['nullable', 'string', 'max:80'],
            'summary' => ['nullable', 'string', 'max:1500'],
            'department_id' => ['nullable', 'uuid'],
            'consultancy_client_id' => ['nullable', 'uuid'],
            'workflow_definition_id' => ['nullable', 'uuid'],
            'workflow_steps_snapshot' => ['nullable', 'array'],
            'headcount' => ['nullable', 'integer', 'min:1', 'max:500'],
            'min_experience_years' => ['nullable', 'numeric', 'min:0', 'max:40'],
            'max_experience_years' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'location' => ['nullable', 'string', 'max:120'],
            'work_mode' => ['nullable', 'in:onsite,hybrid,remote'],
            'employment_type' => ['nullable', 'string', 'max:30'],
            'currency' => ['nullable', 'string', 'max:10'],
            'salary_min' => ['nullable', 'integer', 'min:0'],
            'salary_max' => ['nullable', 'integer', 'min:0'],
            'notice_period_preference' => ['nullable', 'string', 'max:60'],
            'priority' => ['nullable', 'in:low,medium,high,urgent'],
            'clarifying_questions' => ['nullable', 'array'],
            'clarification_answers' => ['nullable', 'array'],
            'skills' => ['nullable', 'array'],
            'skills.*.skill_name' => ['required_with:skills', 'string', 'max:120'],
            'skills.*.category' => ['nullable', 'in:mandatory,preferred'],
            'skills.*.weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'skills.*.min_years' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'skills.*.synonyms' => ['nullable', 'array'],
        ]);

        $requirement = $this->workflow->createRequirement($request->user()->organization, $request->user(), $validated);

        return response()->json([
            'data' => $requirement,
        ], 201);
    }

    public function show(Request $request, HrHiringRequirement $requirement): JsonResponse
    {
        $this->assertTenantOwnership($request, $requirement);

        $requirement->load([
            'skills',
            'workflowDefinition:id,name,category,steps_json',
            'creator:id,name',
            'approver:id,name',
            'sourcingRuns.triggeredBy:id,name',
            'sourcingResults' => fn ($q) => $q->with(['sourceConnection', 'selectedBy:id,name'])->orderByDesc('match_score'),
        ]);

        return response()->json([
            'data' => $requirement,
            'workflow' => $this->workflow->getWorkflowTimeline($requirement),
        ]);
    }

    public function updateSkills(Request $request, HrHiringRequirement $requirement): JsonResponse
    {
        $this->assertTenantOwnership($request, $requirement);

        $validated = $request->validate([
            'skills' => ['required', 'array', 'min:1'],
            'skills.*.skill_name' => ['required', 'string', 'max:120'],
            'skills.*.category' => ['required', 'in:mandatory,preferred'],
            'skills.*.weight' => ['required', 'integer', 'min:1', 'max:100'],
            'skills.*.min_years' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'skills.*.synonyms' => ['nullable', 'array'],
        ]);

        $updated = $this->workflow->syncSkills($requirement, $validated['skills']);

        return response()->json([
            'data' => $updated,
        ]);
    }

    public function clarify(Request $request, HrHiringRequirement $requirement): JsonResponse
    {
        $this->assertTenantOwnership($request, $requirement);

        $validated = $request->validate([
            'answers' => ['required', 'array'],
            'location' => ['nullable', 'string', 'max:120'],
            'work_mode' => ['nullable', 'in:onsite,hybrid,remote'],
            'salary_min' => ['nullable', 'integer', 'min:0'],
            'salary_max' => ['nullable', 'integer', 'min:0'],
            'notice_period_preference' => ['nullable', 'string', 'max:60'],
        ]);

        $updated = $this->workflow->submitClarifications($requirement, $validated['answers'], $validated);

        return response()->json([
            'data' => $updated,
        ]);
    }

    public function approve(Request $request, HrHiringRequirement $requirement): JsonResponse
    {
        $this->assertTenantOwnership($request, $requirement);

        $validated = $request->validate([
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $approved = $this->workflow->approveRequirement(
            $requirement,
            $request->user(),
            $validated['approval_notes'] ?? null
        );

        return response()->json([
            'data' => $approved,
            'workflow' => $this->workflow->getWorkflowTimeline($approved),
        ]);
    }

    public function source(Request $request, HrHiringRequirement $requirement): JsonResponse
    {
        $this->assertTenantOwnership($request, $requirement);

        $validated = $request->validate([
            'source_connection_ids' => ['required', 'array', 'min:1'],
            'source_connection_ids.*' => ['required', 'uuid'],
        ]);

        $run = $this->workflow->runSourcing(
            $requirement,
            $request->user(),
            $validated['source_connection_ids']
        );

        return response()->json([
            'data' => $run,
            'requirement' => $requirement->fresh(['skills', 'approver:id,name']),
            'workflow' => $this->workflow->getWorkflowTimeline($requirement->fresh()),
        ], 201);
    }

    public function workflow(Request $request, HrHiringRequirement $requirement): JsonResponse
    {
        $this->assertTenantOwnership($request, $requirement);

        return response()->json([
            'data' => $this->workflow->getWorkflowTimeline($requirement),
        ]);
    }

    public function selectCandidate(Request $request, HrHiringRequirement $requirement): JsonResponse
    {
        $this->assertTenantOwnership($request, $requirement);

        $validated = $request->validate([
            'result_id' => ['required', 'uuid'],
            'hr_selection_status' => ['required', 'in:discovered,selected,shortlisted,rejected,promoted_to_ats'],
            'hr_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = HrSourcingResult::query()
            ->where('organization_id', $request->user()->organization_id)
            ->findOrFail($validated['result_id']);

        $updated = $this->workflow->updateCandidateSelection(
            $requirement,
            $result,
            $request->user(),
            $validated['hr_selection_status'],
            $validated['hr_notes'] ?? null
        );

        return response()->json([
            'data' => $updated,
            'workflow' => $this->workflow->getWorkflowTimeline($requirement->fresh()),
        ]);
    }

    private function assertTenantOwnership(Request $request, HrHiringRequirement $requirement): void
    {
        if ($requirement->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: hiring requirement belongs to another organization.');
        }
    }
}
