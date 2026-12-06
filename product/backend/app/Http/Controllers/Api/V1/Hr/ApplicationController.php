<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrApplication;
use App\Models\HrCandidate;
use App\Models\HrJobPosting;
use App\Services\Hr\RecruitmentAccessService;
use App\Services\Hr\RecruitmentPipelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApplicationController extends Controller
{
    public function __construct(
        private readonly RecruitmentAccessService $access,
        private readonly RecruitmentPipelineService $pipeline
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $query = HrApplication::query()
            ->with(['candidate:id,name,email,phone,experience_years,ai_match_score', 'jobPosting:id,title,organization_id', 'latestScreening']);

        if ($allowedOrgIds !== null) {
            $query->whereIn('organization_id', $allowedOrgIds);
        }

        if ($this->access->isClientPortalRole($user)) {
            $query->where('submitted_to_client', true);
        }

        if ($jobId = $request->query('job_posting_id')) {
            $query->where('job_posting_id', $jobId);
        }

        if ($stage = $request->query('stage')) {
            $query->where('stage', $stage);
        }

        $applications = $query->latest()->get()
            ->filter(fn (HrApplication $app) => $this->access->canAccessApplication($user, $app))
            ->values();

        return response()->json(['data' => $applications]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'job_posting_id' => ['required', 'uuid', 'exists:hr_job_postings,id'],
            'candidate_id' => ['required', 'uuid', 'exists:hr_candidates,id'],
            'source' => ['nullable', 'string', 'max:40'],
            'answers_json' => ['nullable', 'array'],
            'submitted_to_client' => ['nullable', 'boolean'],
        ]);

        $job = HrJobPosting::findOrFail($validated['job_posting_id']);
        $candidate = HrCandidate::findOrFail($validated['candidate_id']);

        abort_unless($this->access->canAccessJob($user, $job), 403);
        abort_unless($candidate->organization_id === $job->organization_id, 422, 'Candidate and job must belong to the same organization.');

        $existing = HrApplication::query()
            ->where('job_posting_id', $job->id)
            ->where('candidate_id', $candidate->id)
            ->first();

        if ($existing) {
            return response()->json(['message' => 'Candidate has already applied to this job.', 'data' => $existing], 409);
        }

        $application = $this->pipeline->createApplication($job, $candidate, $user, [
            'source' => $validated['source'] ?? 'manual',
            'answers_json' => $validated['answers_json'] ?? null,
            'submitted_to_client' => (bool) ($validated['submitted_to_client'] ?? false),
        ]);

        return response()->json(['data' => $application], 201);
    }

    public function show(Request $request, HrApplication $application): JsonResponse
    {
        abort_unless($this->access->canAccessApplication($request->user(), $application), 403);

        return response()->json([
            'data' => $application->load(['candidate', 'jobPosting', 'latestScreening', 'stageHistory.actor:id,name']),
        ]);
    }

    public function screen(Request $request, HrApplication $application): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessApplication($user, $application), 403);

        $screening = $this->pipeline->screenApplication($application, $user);

        return response()->json(['data' => $screening], 201);
    }

    public function updateStage(Request $request, HrApplication $application): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessApplication($user, $application), 403);

        $validated = $request->validate([
            'stage' => ['required', Rule::in(array_keys(HrApplication::PIPELINE_STAGES))],
            'reason' => ['nullable', 'string', 'max:500'],
            'submitted_to_client' => ['nullable', 'boolean'],
        ]);

        $updated = $this->pipeline->transitionStage(
            $application,
            $validated['stage'],
            $user,
            $validated['reason'] ?? null,
            array_key_exists('submitted_to_client', $validated) ? (bool) $validated['submitted_to_client'] : null
        );

        return response()->json(['data' => $updated]);
    }

    public function history(Request $request, HrApplication $application): JsonResponse
    {
        abort_unless($this->access->canAccessApplication($request->user(), $application), 403);

        return response()->json([
            'data' => $application->stageHistory()->with('actor:id,name,email')->get(),
        ]);
    }
}
