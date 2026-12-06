<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrCandidateScreening;
use App\Models\HrJobPosting;
use App\Services\Hr\RecruitmentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class JobController extends Controller
{
    public function __construct(
        private readonly RecruitmentAccessService $access
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $query = HrJobPosting::query()
            ->with(['department:id,name', 'organization:id,name'])
            ->withCount('applications');

        if ($allowedOrgIds !== null) {
            $query->whereIn('organization_id', $allowedOrgIds);
        }

        if ($orgFilter = $request->query('organization_id')) {
            abort_unless($this->access->canAccessOrganization($user, $orgFilter), 403);
            $query->where('organization_id', $orgFilter);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $jobs = $query->latest()->get()->filter(fn (HrJobPosting $job) => $this->access->canAccessJob($user, $job))->values();

        return response()->json(['data' => $jobs]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
            'department_id' => ['nullable', 'uuid', 'exists:hr_departments,id'],
            'title' => ['required', 'string', 'max:150'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'work_mode' => ['required', Rule::in(['onsite', 'hybrid', 'remote'])],
            'location' => ['nullable', 'string', 'max:120'],
            'experience_range' => ['nullable', 'string', 'max:60'],
            'salary_range' => ['nullable', 'string', 'max:80'],
            'currency' => ['nullable', 'string', 'size:3'],
            'skills_required' => ['nullable', 'array'],
            'skills_required.*' => ['string', 'max:80'],
            'scoring_weights' => ['nullable', 'array'],
            'custom_questions' => ['nullable', 'array'],
            'description' => ['required', 'string', 'max:10000'],
            'openings_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'hiring_manager_id' => ['nullable', 'uuid', 'exists:users,id'],
        ]);

        $targetOrgId = $validated['organization_id'] ?? $user->organization_id;
        abort_unless($targetOrgId && $this->access->canAccessOrganization($user, $targetOrgId), 403);

        $consultancy = $this->access->consultancyForUser($user);

        $job = HrJobPosting::create([
            'organization_id' => $targetOrgId,
            'consultancy_id' => $consultancy && $consultancy->organization_id !== $targetOrgId ? $consultancy->id : null,
            'department_id' => $validated['department_id'] ?? null,
            'title' => trim($validated['title']),
            'slug' => Str::slug($validated['title']) . '-' . Str::lower(Str::random(5)),
            'employment_type' => $validated['employment_type'],
            'work_mode' => $validated['work_mode'],
            'location' => $validated['location'] ?? 'Remote',
            'experience_range' => $validated['experience_range'] ?? null,
            'salary_range' => $validated['salary_range'] ?? null,
            'currency' => strtoupper($validated['currency'] ?? 'INR'),
            'skills_required' => $validated['skills_required'] ?? [],
            'scoring_weights' => $validated['scoring_weights'] ?? HrCandidateScreening::DEFAULT_WEIGHTS,
            'custom_questions' => $validated['custom_questions'] ?? [],
            'description' => trim($validated['description']),
            'openings_count' => $validated['openings_count'] ?? 1,
            'revision_number' => 1,
            'status' => 'draft',
            'approval_status' => 'draft',
            'created_by' => $user->id,
            'hiring_manager_id' => $validated['hiring_manager_id'] ?? null,
        ]);

        return response()->json(['data' => $job], 201);
    }

    public function show(Request $request, HrJobPosting $job): JsonResponse
    {
        abort_unless($this->access->canAccessJob($request->user(), $job), 403);

        return response()->json([
            'data' => $job->load(['department:id,name', 'organization:id,name', 'hiringManager:id,name,email'])->loadCount('applications'),
        ]);
    }

    public function update(Request $request, HrJobPosting $job): JsonResponse
    {
        abort_unless($this->access->canAccessJob($request->user(), $job), 403);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:150'],
            'description' => ['sometimes', 'string', 'max:10000'],
            'location' => ['sometimes', 'nullable', 'string', 'max:120'],
            'salary_range' => ['sometimes', 'nullable', 'string', 'max:80'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'skills_required' => ['sometimes', 'array'],
            'scoring_weights' => ['sometimes', 'array'],
            'openings_count' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'status' => ['sometimes', Rule::in(['draft', 'pending_approval', 'approved', 'published', 'on_hold', 'closed'])],
        ]);

        if (isset($validated['currency'])) {
            $validated['currency'] = strtoupper($validated['currency']);
        }
        $validated['revision_number'] = (int) $job->revision_number + 1;

        $job->update($validated);

        return response()->json(['data' => $job->fresh()]);
    }

    public function submitApproval(Request $request, HrJobPosting $job): JsonResponse
    {
        abort_unless($this->access->canAccessJob($request->user(), $job), 403);

        $job->update([
            'status' => 'pending_approval',
            'approval_status' => 'pending_approval',
        ]);

        return response()->json(['data' => $job->fresh()]);
    }

    public function publish(Request $request, HrJobPosting $job): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessJob($user, $job), 403);

        $job->update([
            'status' => 'published',
            'approval_status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'published_at' => now(),
        ]);

        return response()->json(['data' => $job->fresh()]);
    }
}
