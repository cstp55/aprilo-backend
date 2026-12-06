<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrCandidate;
use App\Models\HrCandidateConsent;
use App\Services\Hr\RecruitmentAccessService;
use App\Services\Hr\RecruitmentPipelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CandidateController extends Controller
{
    public function __construct(
        private readonly RecruitmentAccessService $access,
        private readonly RecruitmentPipelineService $pipeline
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $query = HrCandidate::query()->withCount('applications');

        if ($allowedOrgIds !== null) {
            $query->whereIn('organization_id', $allowedOrgIds);
        }

        if ($this->access->isClientPortalRole($user)) {
            $query->whereHas('applications', fn ($q) => $q->where('submitted_to_client', true));
        }

        if ($orgFilter = $request->query('organization_id')) {
            abort_unless($this->access->canAccessOrganization($user, $orgFilter), 403);
            $query->where('organization_id', $orgFilter);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('current_company', 'like', "%{$search}%");
            });
        }

        return response()->json(['data' => $query->latest()->limit(100)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
            'current_company' => ['nullable', 'string', 'max:120'],
            'experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'current_ctc' => ['nullable', 'string', 'max:60'],
            'expected_ctc' => ['nullable', 'string', 'max:60'],
            'source' => ['nullable', 'string', 'max:40'],
            'resume_text' => ['nullable', 'string', 'max:15000'],
            'skills' => ['nullable', 'array'],
            'skills.*' => ['string', 'max:80'],
            'consent_given' => ['nullable', 'boolean'],
        ]);

        $targetOrgId = $validated['organization_id'] ?? $user->organization_id;
        abort_unless($targetOrgId && $this->access->canAccessOrganization($user, $targetOrgId), 403);

        // PRD v2.0 Section 4.3: Flag potential duplicates without auto-merging
        $duplicates = $this->pipeline->findPotentialDuplicates(
            $targetOrgId,
            $validated['email'],
            $validated['phone'] ?? null
        );

        $consultancy = $this->access->consultancyForUser($user);

        $candidate = HrCandidate::create([
            'organization_id' => $targetOrgId,
            'consultancy_id' => $consultancy && $consultancy->organization_id !== $targetOrgId ? $consultancy->id : null,
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'normalized_email' => $this->pipeline->normalizeEmail($validated['email']),
            'phone' => $validated['phone'] ?? null,
            'normalized_phone' => $this->pipeline->normalizePhone($validated['phone'] ?? null),
            'location' => $validated['location'] ?? null,
            'current_company' => $validated['current_company'] ?? null,
            'experience_years' => $validated['experience_years'] ?? null,
            'notice_period_days' => $validated['notice_period_days'] ?? null,
            'current_ctc' => $validated['current_ctc'] ?? null,
            'expected_ctc' => $validated['expected_ctc'] ?? null,
            'source' => $validated['source'] ?? 'manual',
            'resume_text' => $validated['resume_text'] ?? null,
            'skills' => $validated['skills'] ?? [],
            'stage' => 'applied',
        ]);

        if ($request->boolean('consent_given', true)) {
            HrCandidateConsent::create([
                'organization_id' => $targetOrgId,
                'candidate_id' => $candidate->id,
                'purpose' => 'recruitment_processing',
                'policy_version' => 'v2.0',
                'consented' => true,
                'consented_at' => now(),
                'ip_address' => $request->ip(),
            ]);
        }

        return response()->json([
            'data' => $candidate,
            'potential_duplicates' => $duplicates->map(fn (HrCandidate $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'email' => $d->email,
                'phone' => $d->phone,
            ])->values(),
        ], 201);
    }

    public function show(Request $request, HrCandidate $candidate): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessOrganization($user, $candidate->organization_id), 403);

        if ($this->access->isClientPortalRole($user)) {
            $hasSubmitted = $candidate->applications()->where('submitted_to_client', true)->exists();
            abort_unless($hasSubmitted, 403);
        }

        return response()->json([
            'data' => $candidate->load(['applications.jobPosting:id,title', 'documents', 'consents']),
        ]);
    }
}
