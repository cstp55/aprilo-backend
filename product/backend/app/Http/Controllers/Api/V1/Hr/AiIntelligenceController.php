<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrAiUsageLog;
use App\Models\HrCandidate;
use App\Services\Hr\HrAiIntelligenceService;
use App\Services\Hr\RecruitmentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiIntelligenceController extends Controller
{
    public function __construct(
        private readonly HrAiIntelligenceService $ai,
        private readonly RecruitmentAccessService $access
    ) {}

    public function generateJd(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:120'],
            'experience_range' => ['nullable', 'string', 'max:60'],
            'location' => ['nullable', 'string', 'max:120'],
            'skills_required' => ['nullable', 'array'],
            'skills_required.*' => ['string', 'max:80'],
        ]);

        $jd = $this->ai->generateJobDescription($user->organization, $validated, $user);

        return response()->json(['data' => $jd]);
    }

    public function uploadResume(Request $request, HrCandidate $candidate): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessOrganization($user, $candidate->organization_id), 403);

        $request->validate([
            'resume' => ['required', 'file', 'mimes:pdf,doc,docx,txt', 'max:10240'],
        ]);

        $doc = $this->ai->uploadAndParseResume(
            $candidate->organization,
            $candidate,
            $request->file('resume'),
            $user
        );

        return response()->json([
            'data' => [
                'document' => $doc,
                'candidate' => $candidate->fresh(),
            ],
        ], 201);
    }

    public function correctParsedProfile(Request $request, HrCandidate $candidate): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessOrganization($user, $candidate->organization_id), 403);

        $validated = $request->validate([
            'skills' => ['nullable', 'array'],
            'skills.*' => ['string', 'max:80'],
            'experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'location' => ['nullable', 'string', 'max:120'],
        ]);

        $parsed = array_merge($candidate->parsed_profile ?? [], $validated, [
            'human_reviewed_by' => $user->id,
            'human_reviewed_at' => now()->toIso8601String(),
            'requires_human_review' => false,
        ]);

        $candidate->update(array_merge($validated, ['parsed_profile' => $parsed]));

        return response()->json(['data' => $candidate->fresh()]);
    }

    public function usage(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $query = HrAiUsageLog::query();
        if ($allowedOrgIds !== null) {
            $query->whereIn('organization_id', $allowedOrgIds);
        }

        $logs = $query->latest()->limit(50)->get();

        return response()->json([
            'data' => [
                'total_calls' => $logs->count(),
                'total_tokens_estimated' => (int) $logs->sum('tokens_estimated'),
                'recent_logs' => $logs,
            ],
        ]);
    }
}
