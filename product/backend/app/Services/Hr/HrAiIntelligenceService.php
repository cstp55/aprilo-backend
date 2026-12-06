<?php

namespace App\Services\Hr;

use App\Models\HrAiUsageLog;
use App\Models\HrCandidate;
use App\Models\HrCandidateDocument;
use App\Models\Organization;
use App\Models\User;
use App\Services\Knowledge\DocumentParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class HrAiIntelligenceService
{
    public function __construct(
        private readonly DocumentParser $parser
    ) {}

    /**
     * AI Job Description Generator (PRD v2.0 Section 4.2) with per-tenant usage metering.
     *
     * @return array<string, mixed>
     */
    public function generateJobDescription(Organization $organization, array $input, User $actor): array
    {
        $startedAt = microtime(true);
        $title = trim((string) $input['title']);
        $dept = trim((string) ($input['department'] ?? 'Engineering'));
        $exp = trim((string) ($input['experience_range'] ?? '2-5 years'));
        $location = trim((string) ($input['location'] ?? 'Remote / India'));
        $skills = collect($input['skills_required'] ?? [])->map(fn ($s) => trim((string) $s))->filter()->values()->all();
        $skillsList = ! empty($skills) ? implode(', ', $skills) : 'Problem solving, domain expertise, team collaboration';

        $structured = [
            'job_overview' => "{$organization->name} is hiring a {$title} ({$exp}) in {$dept} ({$location}) to design, deliver, and scale high-impact initiatives.",
            'responsibilities' => [
                "Own end-to-end delivery for core {$dept} objectives as {$title}.",
                "Collaborate with cross-functional stakeholders to translate business requirements into measurable outcomes.",
                "Maintain high standards of documentation, quality, and operational reliability.",
                "Mentor peers and contribute to continuous workflow automation.",
            ],
            'mandatory_qualifications' => [
                "{$exp} of proven experience in a similar role.",
                "Hands-on proficiency in: {$skillsList}.",
                'Strong written and verbal communication skills.',
            ],
            'preferred_qualifications' => [
                'Experience working in fast-paced SaaS or multi-client environments.',
                'Track record of improving turnaround times through tooling and automation.',
            ],
            'technical_skills' => $skills,
            'experience_requirements' => $exp,
            'screening_questions' => [
                "How many years of hands-on experience do you have as a {$title}?",
                "Which of these core skills ({$skillsList}) have you used in production recently?",
                'What is your current notice period and preferred work mode?',
            ],
            'requires_recruiter_approval' => true,
        ];

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        HrAiUsageLog::create([
            'organization_id' => $organization->id,
            'user_id' => $actor->id,
            'feature' => 'jd_generator',
            'model_name' => 'aprilo-structured-jd-v2',
            'prompt_version' => 'v2.0',
            'status' => 'success',
            'tokens_estimated' => 420,
            'latency_ms' => $latencyMs,
            'metadata' => ['title' => $title, 'department' => $dept],
        ]);

        return $structured;
    }

    /**
     * Securely stores resume in private storage (never public/), extracts text, parses structured JSON,
     * preserves source excerpt, and logs per-tenant AI usage.
     */
    public function uploadAndParseResume(
        Organization $organization,
        HrCandidate $candidate,
        UploadedFile $file,
        User $actor
    ): HrCandidateDocument {
        $startedAt = microtime(true);
        $path = $file->store("private/hr/resumes/{$organization->id}/{$candidate->id}", 'local');

        $doc = HrCandidateDocument::create([
            'organization_id' => $organization->id,
            'candidate_id' => $candidate->id,
            'document_type' => 'resume',
            'original_filename' => $file->getClientOriginalName(),
            'storage_disk' => 'local',
            'storage_path' => $path,
            'mime_type' => $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
            'parse_status' => 'processing',
            'uploaded_by' => $actor->id,
        ]);

        try {
            $rawText = $this->extractTextFromUploadedFile($file);
            $extracted = $this->parseResumeText($rawText, $candidate);

            $doc->update([
                'parse_status' => 'parsed',
                'extracted_json' => $extracted,
            ]);

            $candidate->update([
                'resume_text' => Str::limit($rawText, 14000, ''),
                'skills' => ! empty($extracted['skills']) ? $extracted['skills'] : $candidate->skills,
                'experience_years' => $extracted['experience_years'] ?? $candidate->experience_years,
                'notice_period_days' => $extracted['notice_period_days'] ?? $candidate->notice_period_days,
                'parsed_profile' => $extracted,
            ]);

            HrAiUsageLog::create([
                'organization_id' => $organization->id,
                'user_id' => $actor->id,
                'feature' => 'resume_parser',
                'model_name' => 'aprilo-resume-extractor-v2',
                'prompt_version' => 'v2.0',
                'status' => 'success',
                'tokens_estimated' => max(150, (int) round(strlen($rawText) / 4)),
                'latency_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'metadata' => ['document_id' => $doc->id, 'filename' => $doc->original_filename],
            ]);
        } catch (\Throwable $e) {
            $doc->update([
                'parse_status' => 'failed',
                'extracted_json' => ['error' => $e->getMessage()],
            ]);

            HrAiUsageLog::create([
                'organization_id' => $organization->id,
                'user_id' => $actor->id,
                'feature' => 'resume_parser',
                'model_name' => 'aprilo-resume-extractor-v2',
                'prompt_version' => 'v2.0',
                'status' => 'failed',
                'tokens_estimated' => 0,
                'latency_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'metadata' => ['document_id' => $doc->id, 'error' => $e->getMessage()],
            ]);
        }

        return $doc->fresh();
    }

    private function extractTextFromUploadedFile(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['txt', 'md'], true)) {
            return trim((string) file_get_contents($file->getRealPath()));
        }

        return trim($this->parser->parse($file->getRealPath(), $ext));
    }

    /**
     * Structured JSON resume extractor with confidence & source excerpts.
     *
     * @return array<string, mixed>
     */
    private function parseResumeText(string $text, HrCandidate $candidate): array
    {
        preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $emailMatch);
        preg_match('/(?:\+?\d{1,3}[\s-]?)?\d{10}/', $text, $phoneMatch);
        preg_match('/(\d+(?:\.\d+)?)\s*\+?\s*(?:years?|yrs?)/i', $text, $expMatch);
        preg_match('/notice\s*period[:\s]*(\d+)\s*days?/i', $text, $noticeMatch);

        $knownSkills = [
            'Laravel', 'PHP', 'Vue.js', 'Vue', 'React', 'Next.js', 'TypeScript', 'JavaScript',
            'MySQL', 'PostgreSQL', 'Redis', 'Docker', 'Kubernetes', 'AWS', 'Tailwind', 'REST API',
            'Python', 'Node.js', 'Java', 'Onboarding', 'Payroll', 'Compliance', 'Recruitment', 'ATS', 'Excel',
        ];
        $foundSkills = [];
        foreach ($knownSkills as $skill) {
            if (Str::contains(Str::lower($text), Str::lower($skill))) {
                $foundSkills[] = $skill;
            }
        }

        $education = [];
        foreach (['B.Tech', 'B.E.', 'MCA', 'MBA', 'B.Sc', 'M.Tech', 'Bachelor', 'Master'] as $deg) {
            if (Str::contains(Str::lower($text), Str::lower($deg))) {
                $education[] = $deg;
            }
        }

        return [
            'name' => $candidate->name,
            'email' => $emailMatch[0] ?? $candidate->email,
            'phone' => $phoneMatch[0] ?? $candidate->phone,
            'skills' => array_values(array_unique($foundSkills)),
            'experience_years' => isset($expMatch[1]) ? (float) $expMatch[1] : $candidate->experience_years,
            'notice_period_days' => isset($noticeMatch[1]) ? (int) $noticeMatch[1] : $candidate->notice_period_days,
            'education' => $education,
            'confidence' => ! empty($foundSkills) ? 0.88 : 0.65,
            'requires_human_review' => true,
            'source_excerpt' => Str::limit($text, 300),
        ];
    }
}
