<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrApplication;
use App\Models\HrCandidate;
use App\Models\HrCandidateConsent;
use App\Models\HrJobPosting;
use App\Models\HrOffer;
use App\Models\HrOrganizationSetting;
use App\Models\Organization;
use App\Services\Hr\CandidateLifecycleMailerService;
use App\Services\Hr\HrAiIntelligenceService;
use App\Services\Hr\OfferService;
use App\Services\Hr\RecruitmentPipelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicCareerPortalController extends Controller
{
    public function __construct(
        private readonly RecruitmentPipelineService $pipeline,
        private readonly OfferService $offers,
        private readonly HrAiIntelligenceService $ai,
        private readonly CandidateLifecycleMailerService $mailer
    ) {}

    public function showPublicCareersPage(string $orgSlug, ?string $jobSlug = null): View
    {
        $org = $this->resolveOrganization($orgSlug);
        $brand = HrOrganizationSetting::query()->where('organization_id', $org->id)->first();

        $jobs = HrJobPosting::query()
            ->with('department:id,name')
            ->where('organization_id', $org->id)
            ->whereIn('status', ['published', 'open'])
            ->latest()
            ->get();

        return view('hr.public-careers', [
            'organization' => $org,
            'orgSlug' => Str::slug($org->name),
            'brand' => $brand,
            'jobs' => $jobs,
            'selectedJobSlug' => $jobSlug,
        ]);
    }

    public function careers(string $orgSlug): JsonResponse
    {
        $org = $this->resolveOrganization($orgSlug);

        $jobs = HrJobPosting::query()
            ->with('department:id,name')
            ->where('organization_id', $org->id)
            ->where('status', 'published')
            ->latest('published_at')
            ->get()
            ->map(fn (HrJobPosting $j) => [
                'id' => $j->id,
                'slug' => $j->slug,
                'title' => $j->title,
                'department' => $j->department?->name ?? 'General',
                'employment_type' => $j->employment_type,
                'work_mode' => $j->work_mode,
                'location' => $j->location,
                'experience_range' => $j->experience_range,
                'salary_range' => $j->salary_range,
                'currency' => $j->currency,
                'skills_required' => $j->skills_required ?? [],
                'description' => $j->description,
                'custom_questions' => $j->custom_questions ?? [],
                'openings_count' => $j->openings_count,
                'published_at' => $j->published_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => [
                'organization' => [
                    'name' => $org->name,
                    'slug' => Str::slug($org->name),
                ],
                'vacancies' => $jobs,
            ],
        ]);
    }

    public function apply(Request $request, string $orgSlug, HrJobPosting $job): JsonResponse
    {
        $org = $this->resolveOrganization($orgSlug);
        abort_unless($job->organization_id === $org->id && in_array($job->status, ['published', 'open'], true), 404, 'Vacancy is not open for applications.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
            'experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'expected_ctc' => ['nullable', 'string', 'max:60'],
            'answers_json' => ['nullable', 'array'],
            'consent_given' => ['required', 'accepted'],
            'resume' => ['nullable', 'file', 'mimes:pdf,doc,docx,txt', 'max:10240'],
        ]);

        $normEmail = $this->pipeline->normalizeEmail($validated['email']);
        $normPhone = $this->pipeline->normalizePhone($validated['phone'] ?? null);

        $candidate = HrCandidate::create([
            'organization_id' => $org->id,
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'normalized_email' => $normEmail,
            'phone' => $validated['phone'] ?? null,
            'normalized_phone' => $normPhone,
            'location' => $validated['location'] ?? null,
            'experience_years' => $validated['experience_years'] ?? null,
            'notice_period_days' => $validated['notice_period_days'] ?? null,
            'expected_ctc' => $validated['expected_ctc'] ?? null,
            'source' => 'career_page',
            'stage' => 'applied',
        ]);

        HrCandidateConsent::create([
            'organization_id' => $org->id,
            'candidate_id' => $candidate->id,
            'purpose' => 'recruitment_processing',
            'policy_version' => 'v2.0',
            'consented' => true,
            'consented_at' => now(),
            'ip_address' => $request->ip(),
        ]);

        if ($request->hasFile('resume')) {
            // Store securely on private disk; pass system actor as null-safe creator
            $systemActor = $org->users()->first();
            if ($systemActor) {
                $this->ai->uploadAndParseResume($org, $candidate, $request->file('resume'), $systemActor);
            }
        }

        $application = $this->pipeline->createApplication($job, $candidate, null, [
            'source' => 'career_page',
            'answers_json' => $validated['answers_json'] ?? null,
            'reason' => 'Candidate applied via public career portal',
        ]);

        // Run AI evaluation to classify fit category & send acknowledgement or kind future-role email
        $screening = $this->pipeline->screenApplication($application, null);
        $fitCategory = HrCandidate::resolveFitCategory((int) $screening->match_score);
        $candidate->update([
            'ai_match_score' => (int) $screening->match_score,
            'ai_fit_category' => $fitCategory,
            'ai_summary' => $screening->explanation,
        ]);

        $emailSent = $this->mailer->sendApplicationOutcomeEmail($org, $candidate->fresh(), $job, (int) $screening->match_score);

        return response()->json([
            'data' => [
                'application_id' => $application->id,
                'tracking_token' => $application->tracking_token,
                'job_title' => $job->title,
                'company_name' => $org->name,
                'candidate_email' => $candidate->email,
                'stage' => $application->stage,
                'stage_label' => HrApplication::PIPELINE_STAGES[$application->stage] ?? $application->stage,
                'ai_fit_category' => $fitCategory,
                'email_sent' => $emailSent,
                'message' => 'Congratulations! Your application has been received. Our team will contact you soon.',
            ],
        ], 201);
    }

    public function trackApplication(string $trackingToken): JsonResponse
    {
        $application = HrApplication::query()
            ->with(['jobPosting:id,title', 'organization:id,name', 'candidate:id,name'])
            ->where('tracking_token', $trackingToken)
            ->firstOrFail();

        // Exposes ONLY safe candidate-facing fields (zero internal notes, AI scores, or staff info)
        return response()->json([
            'data' => [
                'organization' => $application->organization->name,
                'job_title' => $application->jobPosting->title,
                'candidate_name' => $application->candidate->name,
                'stage' => $application->stage,
                'stage_label' => HrApplication::PIPELINE_STAGES[$application->stage] ?? $application->stage,
                'updated_at' => $application->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function showOffer(string $acceptanceToken): JsonResponse
    {
        $offer = HrOffer::query()
            ->with(['organization:id,name', 'application.candidate:id,name,email'])
            ->where('acceptance_token', $acceptanceToken)
            ->firstOrFail();

        return response()->json([
            'data' => [
                'offer_number' => $offer->offer_number,
                'organization' => $offer->organization->name,
                'candidate_name' => $offer->application->candidate->name,
                'designation' => $offer->designation,
                'compensation' => $offer->compensation_json,
                'currency' => $offer->currency,
                'joining_date' => $offer->joining_date?->format('Y-m-d'),
                'employment_type' => $offer->employment_type,
                'status' => $offer->status,
                'expires_at' => $offer->expires_at?->toIso8601String(),
            ],
        ]);
    }

    public function respondOffer(Request $request, string $acceptanceToken): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $offer = $this->offers->respondByToken($acceptanceToken, $validated['decision'], $validated['notes'] ?? null);

        return response()->json([
            'data' => [
                'offer_number' => $offer->offer_number,
                'status' => $offer->status,
                'responded_at' => $offer->responded_at?->toIso8601String(),
            ],
        ]);
    }

    private function resolveOrganization(string $orgSlug): Organization
    {
        $byId = Organization::query()->where('id', $orgSlug)->where('status', 'active')->first();
        if ($byId) {
            return $byId;
        }

        $match = Organization::query()
            ->where('status', 'active')
            ->get()
            ->first(fn (Organization $o) => Str::slug($o->name) === Str::lower($orgSlug));

        abort_if(! $match, 404, 'Career portal not found.');

        return $match;
    }
}
