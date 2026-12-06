<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrWorkflowDefinition;
use App\Models\HrWorkflowExecution;
use App\Services\Hr\RecruitmentAccessService;
use App\Services\Hr\WorkflowAutomationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkflowController extends Controller
{
    public function __construct(
        private readonly WorkflowAutomationService $workflows,
        private readonly RecruitmentAccessService $access
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $query = HrWorkflowDefinition::query()->withCount('executions');
        if ($allowedOrgIds !== null) {
            $query->whereIn('organization_id', $allowedOrgIds);
        }

        return response()->json(['data' => $query->latest()->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
            'name' => ['required', 'string', 'max:150'],
            'trigger_event' => ['required', Rule::in([
                'job_created', 'job_approved', 'candidate_applied', 'application_shortlisted',
                'interview_scheduled', 'offer_approved', 'offer_accepted', 'employee_joined',
            ])],
            'conditions_json' => ['nullable', 'array'],
            'actions_json' => ['required', 'array', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $targetOrgId = $validated['organization_id'] ?? $user->organization_id;
        abort_unless($targetOrgId && $this->access->canAccessOrganization($user, $targetOrgId), 403);

        $workflow = HrWorkflowDefinition::create([
            'organization_id' => $targetOrgId,
            'name' => trim($validated['name']),
            'trigger_event' => $validated['trigger_event'],
            'conditions_json' => $validated['conditions_json'] ?? [],
            'actions_json' => $validated['actions_json'],
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'version' => 1,
            'created_by' => $user->id,
        ]);

        return response()->json(['data' => $workflow], 201);
    }

    public function activate(Request $request, HrWorkflowDefinition $workflow): JsonResponse
    {
        abort_unless($this->access->canAccessOrganization($request->user(), $workflow->organization_id), 403);

        $workflow->update(['is_active' => true]);

        return response()->json(['data' => $workflow->fresh()]);
    }

    public function trigger(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
            'trigger_event' => ['required', 'string', 'max:64'],
            'idempotency_key' => ['required', 'string', 'max:80'],
            'context' => ['nullable', 'array'],
            'subject_type' => ['nullable', 'string', 'max:80'],
            'subject_id' => ['nullable', 'string', 'max:64'],
        ]);

        $targetOrgId = $validated['organization_id'] ?? $user->organization_id;
        abort_unless($targetOrgId && $this->access->canAccessOrganization($user, $targetOrgId), 403);

        $executions = $this->workflows->dispatchEvent(
            $targetOrgId,
            $validated['trigger_event'],
            $validated['idempotency_key'],
            $validated['context'] ?? [],
            $validated['subject_type'] ?? null,
            $validated['subject_id'] ?? null
        );

        return response()->json(['data' => $executions]);
    }

    public function executions(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $query = HrWorkflowExecution::query()->with(['definition:id,name,trigger_event', 'steps']);
        if ($allowedOrgIds !== null) {
            $query->whereIn('organization_id', $allowedOrgIds);
        }

        return response()->json(['data' => $query->latest()->limit(50)->get()]);
    }

    public function showExecution(Request $request, HrWorkflowExecution $execution): JsonResponse
    {
        abort_unless($this->access->canAccessOrganization($request->user(), $execution->organization_id), 403);

        return response()->json(['data' => $execution->load(['definition', 'steps'])]);
    }
}
