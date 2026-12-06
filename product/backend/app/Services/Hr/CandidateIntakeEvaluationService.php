<?php

namespace App\Services\Hr;

use App\Models\HrApplication;
use App\Models\HrCandidate;
use App\Models\HrJobPosting;
use App\Models\Organization;
use App\Models\User;
use App\Services\Knowledge\DocumentParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Unified Candidate Intake & AI Resume Evaluation Service.
 * Used by:
 * 1. Manual "+ Add Candidate & Evaluate Resume" in Candidate Pipeline (with PDF/DOCX/TXT upload or text).
 * 2. 1-click "Promote to Candidate Pipeline" from Secured HR Mail Inbox.
 *
 * Parses resume -> extracts skills & experience -> persists/deduplicates Candidate ->
 * creates Application -> runs 5-criteria AI screening -> saves `ai_fit_category`
 * (`best_fit`, `strong_fit`, `potential_fit`, `low_fit`) directly on Candidate profile.
 */
class CandidateIntakeEvaluationService
{
    public function __construct(
        private readonly RecruitmentPipelineService $pipeline,
        private readonly DocumentParser $documentParser
    ) {}

    /**
     * @return array{candidate: HrCandidate, application: HrApplication, screening: \App\Models\HrCandidateScreening, ai_fit_category: string}
     */
    public function intakeAndEvaluate(
        Organization $org,
        User $actor,
        HrJobPosting $job,
        array $data,
        ?UploadedFile $resumeFile = null
    ): array {
        $resumeText = trim((string) ($data['resume_text'] ?? ''));
        $storedPath = null;

        if ($resumeFile) {
            $storedPath = $resumeFile->store('hr-resumes/' . $org->id, 'local');
            $absPath = storage_path('app/private/' . $storedPath);
            if (! file_exists($absPath)) {
                $absPath = storage_path('app/' . $storedPath);
            }
            try {
                $parsed = $this->documentParser->extractText($absPath, $resumeFile->getClientOriginalExtension());
                if (trim($parsed) !== '') {
                    $resumeText = trim($resumeText . "\n" . $parsed);
                }
            } catch (\Throwable) {
                // Keep provided resume_text if binary file cannot be parsed
            }
        }

        $extractedSkills = $this->extractSkillsFromText($resumeText, $data['skills'] ?? []);
        $extractedExp = isset($data['experience_years']) && $data['experience_years'] !== ''
            ? (float) $data['experience_years']
            : $this->extractExperienceYears($resumeText);

        return DB::transaction(function () use ($org, $actor, $job, $data, $resumeText, $storedPath, $extractedSkills, $extractedExp): array {
            $email = isset($data['email']) ? mb_strtolower(trim((string) $data['email'])) : null;
            $phone = isset($data['phone']) ? trim((string) $data['phone']) : null;
            $normalizedPhone = $phone ? preg_replace('/\D+/', '', $phone) : null;

            $candidate = $email
                ? HrCandidate::query()->where('organization_id', $org->id)->where('normalized_email', $email)->first()
                : null;

            if (! $candidate) {
                $candidate = HrCandidate::query()->create([
                    'organization_id' => $org->id,
                    'job_posting_id' => $job->id,
                    'name' => trim((string) $data['name']),
                    'email' => $email,
                    'normalized_email' => $email,
                    'phone' => $phone,
                    'normalized_phone' => $normalizedPhone,
                    'location' => $data['location'] ?? null,
                    'current_company' => $data['current_company'] ?? null,
                    'experience_years' => $extractedExp,
                    'expected_ctc' => $data['expected_ctc'] ?? null,
                    'source' => $data['source'] ?? 'manual',
                    'resume_text' => $resumeText !== '' ? $resumeText : null,
                    'resume_file_path' => $storedPath,
                    'skills' => $extractedSkills,
                    'stage' => 'screening',
                    'notes' => $data['notes'] ?? null,
                ]);
            } else {
                $mergedSkills = array_values(array_unique(array_merge($candidate->skills ?? [], $extractedSkills)));
                $candidate->update([
                    'job_posting_id' => $job->id,
                    'resume_text' => $resumeText !== '' ? $resumeText : $candidate->resume_text,
                    'resume_file_path' => $storedPath ?: $candidate->resume_file_path,
                    'skills' => $mergedSkills,
                    'experience_years' => $extractedExp ?? $candidate->experience_years,
                    'location' => $data['location'] ?: $candidate->location,
                    'current_company' => $data['current_company'] ?: $candidate->current_company,
                ]);
            }

            $application = HrApplication::query()->firstOrCreate(
                [
                    'organization_id' => $org->id,
                    'job_posting_id' => $job->id,
                    'candidate_id' => $candidate->id,
                ],
                [
                    'source' => $data['source'] ?? 'manual',
                    'stage' => 'screening',
                ]
            );

            $screening = $this->pipeline->screenApplication($application, $actor);
            $score = (int) $screening->match_score;
            $fitCategory = HrCandidate::resolveFitCategory($score);

            $candidate->update([
                'ai_match_score' => $score,
                'ai_fit_category' => $fitCategory,
                'ai_summary' => $screening->explanation,
            ]);

            return [
                'candidate' => $candidate->fresh(),
                'application' => $application->fresh(['candidate', 'jobPosting', 'latestScreening']),
                'screening' => $screening,
                'ai_fit_category' => $fitCategory,
            ];
        });
    }

    /**
     * @param array<int, string> $explicitSkills
     * @return array<int, string>
     */
    private function extractSkillsFromText(string $text, array $explicitSkills = []): array
    {
        $catalog = [
            'Java', 'Spring Boot', 'Microservices', 'Kafka', 'Docker', 'Kubernetes', 'AWS',
            'MySQL', 'PostgreSQL', 'SQL', 'REST APIs', 'React', 'Vue.js', 'Next.js',
            'TypeScript', 'JavaScript', 'Node.js', 'Python', 'FastAPI', 'Django',
            'Laravel', 'PHP', 'Redis', 'Terraform', 'CI/CD', 'Git', 'GraphQL', 'MongoDB',
        ];

        $lower = mb_strtolower($text);
        $found = array_filter(array_map(fn ($s) => trim((string) $s), $explicitSkills));

        foreach ($catalog as $skill) {
            if (str_contains($lower, mb_strtolower($skill))) {
                $found[] = $skill;
            }
        }

        return array_values(array_unique($found));
    }

    private function extractExperienceYears(string $text): ?float
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*\+?\s*(?:years?|yrs?)\s+(?:of\s+)?(?:experience|exp)/i', $text, $m)) {
            return (float) $m[1];
        }

        return null;
    }
}
