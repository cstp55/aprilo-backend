<?php

namespace App\Services\Hr;

use App\Models\HrApplication;
use App\Models\HrApplicationStageHistory;
use App\Models\HrCandidate;
use App\Models\HrCandidateScreening;
use App\Models\HrJobPosting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class RecruitmentPipelineService
{
    public function normalizeEmail(?string $email): ?string
    {
        if (! $email) {
            return null;
        }

        return strtolower(trim($email));
    }

    public function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        return $digits !== '' ? $digits : null;
    }

    /**
     * Deterministic duplicate check by normalized email or phone (never auto-merges by AI similarity).
     *
     * @return Collection<int, HrCandidate>
     */
    public function findPotentialDuplicates(string $organizationId, ?string $email, ?string $phone): Collection
    {
        $normEmail = $this->normalizeEmail($email);
        $normPhone = $this->normalizePhone($phone);

        if (! $normEmail && ! $normPhone) {
            return collect();
        }

        return HrCandidate::query()
            ->where('organization_id', $organizationId)
            ->where(function ($q) use ($normEmail, $normPhone) {
                if ($normEmail) {
                    $q->orWhere('normalized_email', $normEmail);
                }
                if ($normPhone) {
                    $q->orWhere('normalized_phone', $normPhone);
                }
            })
            ->get();
    }

    public function createApplication(
        HrJobPosting $job,
        HrCandidate $candidate,
        ?User $actor = null,
        array $meta = []
    ): HrApplication {
        $initialStage = $meta['stage'] ?? 'applied';
        if (! array_key_exists($initialStage, HrApplication::PIPELINE_STAGES)) {
            $initialStage = 'applied';
        }

        $application = HrApplication::create([
            'organization_id' => $job->organization_id,
            'consultancy_id' => $meta['consultancy_id'] ?? $job->consultancy_id,
            'job_posting_id' => $job->id,
            'candidate_id' => $candidate->id,
            'assigned_recruiter_id' => $meta['assigned_recruiter_id'] ?? $actor?->id,
            'stage' => $initialStage,
            'source' => $meta['source'] ?? $candidate->source ?? 'manual',
            'answers_json' => $meta['answers_json'] ?? null,
            'submitted_to_client' => (bool) ($meta['submitted_to_client'] ?? false),
            'submitted_to_client_at' => ! empty($meta['submitted_to_client']) ? now() : null,
            'tracking_token' => Str::random(48),
        ]);

        HrApplicationStageHistory::create([
            'application_id' => $application->id,
            'from_stage' => null,
            'to_stage' => $initialStage,
            'changed_by' => $actor?->id,
            'reason' => $meta['reason'] ?? 'Application created',
            'metadata' => ['source' => $application->source],
            'changed_at' => now(),
        ]);

        return $application->load(['candidate', 'jobPosting', 'stageHistory']);
    }

    public function transitionStage(
        HrApplication $application,
        string $toStage,
        User $actor,
        ?string $reason = null,
        ?bool $submitToClient = null
    ): HrApplication {
        $fromStage = $application->stage;

        $updates = ['stage' => $toStage];
        if ($toStage === 'rejected' && $reason) {
            $updates['rejection_reason'] = $reason;
        }
        if ($submitToClient !== null) {
            $updates['submitted_to_client'] = $submitToClient;
            $updates['submitted_to_client_at'] = $submitToClient ? now() : null;
        }

        $application->update($updates);

        HrApplicationStageHistory::create([
            'application_id' => $application->id,
            'from_stage' => $fromStage,
            'to_stage' => $toStage,
            'changed_by' => $actor->id,
            'reason' => $reason,
            'metadata' => [
                'submitted_to_client' => $application->submitted_to_client,
            ],
            'changed_at' => now(),
        ]);

        if ($fromStage !== $toStage) {
            app(CandidateLifecycleMailerService::class)->sendStageTransitionEmail($application, $toStage);
        }

        return $application->fresh(['candidate', 'jobPosting', 'stageHistory', 'latestScreening']);
    }

    /**
     * Configurable 5-criteria weighted screening per PRD v2.0 Section 4.5.
     * Decision support only — never auto-rejects.
     */
    public function screenApplication(HrApplication $application, ?User $actor = null): HrCandidateScreening
    {
        $application->loadMissing(['jobPosting', 'candidate']);
        $job = $application->jobPosting;
        $candidate = $application->candidate;

        $weights = array_merge(
            HrCandidateScreening::DEFAULT_WEIGHTS,
            is_array($job->scoring_weights) ? $job->scoring_weights : []
        );

        $weightSum = max(1, array_sum($weights));
        $requiredSkills = collect($job->skills_required ?? [])
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->values();

        $corpus = Str::lower(implode(' ', array_filter([
            $candidate->resume_text,
            is_array($candidate->skills) ? implode(' ', $candidate->skills) : null,
            $candidate->current_company,
            $candidate->notes,
        ])));

        $matched = [];
        $missing = [];
        foreach ($requiredSkills as $skill) {
            if (Str::contains($corpus, Str::lower($skill))) {
                $matched[] = $skill;
            } else {
                $missing[] = $skill;
            }
        }

        $skillsRatio = $requiredSkills->isNotEmpty()
            ? count($matched) / $requiredSkills->count()
            : 0.65;

        $expRatio = 0.5;
        if ($candidate->experience_years !== null) {
            $expRatio = min(1.0, max(0.25, ((float) $candidate->experience_years) / 4.0));
        }

        $domainRatio = strlen(trim((string) $candidate->resume_text)) >= 60 ? 0.8 : 0.5;
        $eduRatio = Str::contains($corpus, ['b.tech', 'b.e', 'mca', 'mba', 'bachelor', 'master', 'certified', 'degree']) ? 0.9 : 0.6;
        $otherRatio = $candidate->notice_period_days !== null && $candidate->notice_period_days <= 45 ? 0.9 : 0.7;

        $breakdown = [
            'required_skills' => round($skillsRatio * 100),
            'relevant_experience' => round($expRatio * 100),
            'domain_knowledge' => round($domainRatio * 100),
            'education_certifications' => round($eduRatio * 100),
            'other_criteria' => round($otherRatio * 100),
        ];

        $weightedScore = (int) round((
            ($breakdown['required_skills'] * ($weights['required_skills'] ?? 35)) +
            ($breakdown['relevant_experience'] * ($weights['relevant_experience'] ?? 25)) +
            ($breakdown['domain_knowledge'] * ($weights['domain_knowledge'] ?? 20)) +
            ($breakdown['education_certifications'] * ($weights['education_certifications'] ?? 10)) +
            ($breakdown['other_criteria'] * ($weights['other_criteria'] ?? 10))
        ) / $weightSum);

        $weightedScore = min(99, max(15, $weightedScore));

        $questions = [];
        foreach (array_slice($missing, 0, 3) as $gapSkill) {
            $questions[] = "Can you describe your hands-on experience or transferable work related to {$gapSkill}?";
        }
        if (empty($questions)) {
            $questions[] = "Walk us through your most complex production delivery relevant to {$job->title}.";
        }

        $explanationParts = [];
        if (! empty($matched)) {
            $explanationParts[] = 'Matched skills: ' . implode(', ', $matched);
        }
        if (! empty($missing)) {
            $explanationParts[] = 'Missing mandatory skills to verify: ' . implode(', ', $missing);
        }
        $explanationParts[] = 'Decision support score only; recruiter review required.';

        $screening = HrCandidateScreening::create([
            'organization_id' => $application->organization_id,
            'application_id' => $application->id,
            'match_score' => $weightedScore,
            'weights_used' => $weights,
            'criteria_breakdown' => $breakdown,
            'matched_skills' => $matched,
            'missing_skills' => $missing,
            'screening_questions' => $questions,
            'explanation' => implode(' | ', $explanationParts),
            'scoring_version' => 'v2.0-weighted',
            'model_name' => 'deterministic-weighted',
            'reviewed_by' => $actor?->id,
            'reviewed_at' => $actor ? now() : null,
        ]);

        // Keep candidate summary synced for quick list previews
        $candidate->update([
            'ai_match_score' => $weightedScore,
            'ai_summary' => $screening->explanation,
        ]);

        return $screening;
    }

    public function recordOverride(
        HrCandidateScreening $screening,
        string $decision,
        string $reason,
        User $reviewer
    ): HrCandidateScreening {
        $screening->update([
            'recruiter_override_decision' => $decision,
            'recruiter_override_reason' => trim($reason),
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        return $screening->fresh();
    }
}
