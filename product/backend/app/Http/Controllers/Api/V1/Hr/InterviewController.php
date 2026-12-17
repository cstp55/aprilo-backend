<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrApplication;
use App\Models\HrInterview;
use App\Services\Hr\InterviewService;
use App\Services\Hr\RecruitmentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InterviewController extends Controller
{
    public function __construct(
        private readonly InterviewService $interviews,
        private readonly RecruitmentAccessService $access
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $query = HrInterview::query()
            ->with(['application.candidate:id,name,email', 'application.jobPosting:id,title', 'interviewers.user:id,name,email', 'feedback']);

        if ($allowedOrgIds !== null) {
            $query->whereIn('organization_id', $allowedOrgIds);
        }

        if ($appId = $request->query('application_id')) {
            $query->where('application_id', $appId);
        }

        $items = $query->orderBy('scheduled_at')->get()
            ->filter(fn (HrInterview $i) => $i->application && $this->access->canAccessApplication($user, $i->application))
            ->values();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'application_id' => ['required', 'uuid', 'exists:hr_applications,id'],
            'round_name' => ['required', 'string', 'max:100'],
            'round_type' => ['nullable', Rule::in(array_keys(HrInterview::ROUND_TYPES))],
            'round_number' => ['nullable', 'integer', 'min:1', 'max:20'],
            'mode' => ['nullable', Rule::in(['video', 'phone', 'in_person'])],
            'meeting_link' => ['nullable', 'url', 'max:500'],
            'location' => ['nullable', 'string', 'max:255'],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:240'],
            'timezone' => ['nullable', 'timezone'],
            'interviewer_ids' => ['nullable', 'array'],
            'interviewer_ids.*' => ['uuid', 'exists:users,id'],
        ]);

        $application = HrApplication::findOrFail($validated['application_id']);
        abort_unless($this->access->canAccessApplication($user, $application), 403);

        $interview = $this->interviews->schedule($application, $validated, $user);

        return response()->json(['data' => $interview], 201);
    }

    public function update(Request $request, HrInterview $interview): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessApplication($user, $interview->application), 403);

        $validated = $request->validate([
            'round_name' => ['sometimes', 'string', 'max:100'],
            'round_type' => ['sometimes', Rule::in(array_keys(HrInterview::ROUND_TYPES))],
            'mode' => ['sometimes', Rule::in(['video', 'phone', 'in_person'])],
            'meeting_link' => ['sometimes', 'nullable', 'url', 'max:500'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'scheduled_at' => ['sometimes', 'date'],
            'duration_minutes' => ['sometimes', 'integer', 'min:15', 'max:240'],
            'timezone' => ['sometimes', 'timezone'],
            'status' => ['sometimes', Rule::in(['scheduled', 'rescheduled', 'completed', 'cancelled', 'no_show'])],
            'outcome' => ['sometimes', Rule::in(['pending', 'strong_yes', 'pass', 'fail', 'no_decision'])],
            'interviewer_ids' => ['sometimes', 'array'],
            'interviewer_ids.*' => ['uuid', 'exists:users,id'],
        ]);

        return response()->json(['data' => $this->interviews->update($interview, $validated)]);
    }

    public function feedback(Request $request, HrInterview $interview): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessApplication($user, $interview->application), 403);

        $validated = $request->validate([
            'overall_rating' => ['required', 'integer', 'min:1', 'max:5'],
            'scorecard_json' => ['nullable', 'array'],
            'recommendation' => ['required', Rule::in(['strong_yes', 'yes', 'no', 'strong_no'])],
            'strengths' => ['nullable', 'string', 'max:2000'],
            'concerns' => ['nullable', 'string', 'max:2000'],
        ]);

        $feedback = $this->interviews->submitFeedback($interview, $validated, $user);

        return response()->json(['data' => $feedback], 201);
    }
}
