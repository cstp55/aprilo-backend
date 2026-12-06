<?php

namespace App\Services\Hr;

use App\Models\HrAgentExecution;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * Requirement Analyst AI Agent.
 *
 * Parses natural-language hiring prompts (e.g. "I need four Java developers
 * with 4-7 years of experience in Hyderabad, with Spring Boot and Microservices")
 * into structured requirement fields, mandatory/preferred skills with weights &
 * synonyms, and targeted clarifying questions.
 *
 * Uses tenant's configured Gemini API key when available and transparently
 * falls back to deterministic structured NLP parsing — always recording the
 * exact `execution_mode` in `hr_agent_executions`.
 */
class RequirementAnalystService
{
    private const NUMBER_WORDS = [
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5,
        'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
        'eleven' => 11, 'twelve' => 12, 'fifteen' => 15, 'twenty' => 20,
    ];

    private const KNOWN_LOCATIONS = [
        'Hyderabad', 'Bengaluru', 'Bangalore', 'Pune', 'Mumbai', 'Chennai',
        'Delhi', 'Noida', 'Gurugram', 'Gurgaon', 'Kolkata', 'Ahmedabad',
        'Remote', 'Indore', 'Jaipur', 'Kochi', 'Chandigarh',
    ];

    private const SKILL_CATALOG = [
        'java' => ['name' => 'Java', 'synonyms' => ['Core Java', 'Java 17', 'Java 11', 'J2EE']],
        'spring boot' => ['name' => 'Spring Boot', 'synonyms' => ['SpringBoot', 'Spring Framework', 'Spring Cloud']],
        'microservices' => ['name' => 'Microservices', 'synonyms' => ['Microservice Architecture', 'Distributed Systems']],
        'kafka' => ['name' => 'Kafka', 'synonyms' => ['Apache Kafka', 'Event Streaming']],
        'docker' => ['name' => 'Docker', 'synonyms' => ['Containers', 'Containerization']],
        'kubernetes' => ['name' => 'Kubernetes', 'synonyms' => ['K8s', 'EKS', 'GKE']],
        'aws' => ['name' => 'AWS', 'synonyms' => ['Amazon Web Services', 'EC2', 'ECS', 'Lambda']],
        'sql' => ['name' => 'SQL', 'synonyms' => ['MySQL', 'PostgreSQL', 'Oracle SQL', 'RDBMS']],
        'rest' => ['name' => 'REST APIs', 'synonyms' => ['RESTful APIs', 'Web Services', 'OpenAPI']],
        'react' => ['name' => 'React', 'synonyms' => ['React.js', 'Next.js', 'TypeScript']],
        'python' => ['name' => 'Python', 'synonyms' => ['FastAPI', 'Django', 'Flask']],
        'node' => ['name' => 'Node.js', 'synonyms' => ['Express.js', 'NestJS', 'TypeScript']],
        'laravel' => ['name' => 'Laravel', 'synonyms' => ['PHP', 'Eloquent', 'Symfony']],
        'vue' => ['name' => 'Vue.js', 'synonyms' => ['Vue 3', 'Nuxt.js']],
        'devops' => ['name' => 'CI/CD', 'synonyms' => ['Jenkins', 'GitHub Actions', 'Terraform']],
        'redis' => ['name' => 'Redis', 'synonyms' => ['Caching', 'Distributed Cache']],
    ];

    /**
     * Analyze a natural language hiring request.
     *
     * @return array<string, mixed>
     */
    public function analyze(Organization $org, string $prompt, ?User $actor = null, ?string $requirementId = null): array
    {
        $startedAt = microtime(true);
        $cleanPrompt = trim($prompt);

        // Deterministic extraction guarantees reliable baseline and schema conformance
        $extracted = $this->deterministicExtract($cleanPrompt);
        $executionMode = 'deterministic_fallback';
        $modelProvider = 'aprilo_structured_parser_v3';

        // Optionally enrich via Gemini AI Gateway ONLY when tenant explicitly configured a key
        $settings = $org->settings;
        $apiKey = $settings?->gemini_api_key;
        if (is_string($apiKey) && trim($apiKey) !== '' && ! app()->runningUnitTests()) {
            $aiResult = $this->tryGeminiExtraction($apiKey, $settings->gemini_model ?: 'gemini-1.5-flash', $cleanPrompt);
            if ($aiResult !== null) {
                $extracted = array_merge($extracted, $aiResult);
                $executionMode = 'ai_gateway';
                $modelProvider = $settings->gemini_model ?: 'gemini-1.5-flash';
            }
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        $execution = HrAgentExecution::query()->create([
            'organization_id' => $org->id,
            'requirement_id' => $requirementId,
            'agent_key' => 'requirement_analyst',
            'agent_name' => 'Requirement Analyst Agent',
            'action' => 'analyze_hiring_prompt',
            'model_provider' => $modelProvider,
            'execution_mode' => $executionMode,
            'status' => 'completed',
            'input_summary' => mb_substr($cleanPrompt, 0, 240),
            'output_summary' => sprintf(
                'Extracted %s (headcount: %d, exp: %s-%s yrs, location: %s, %d mandatory / %d preferred skills, %d clarifying questions).',
                $extracted['title'],
                $extracted['headcount'],
                $extracted['min_experience_years'] ?? 'any',
                $extracted['max_experience_years'] ?? 'any',
                $extracted['location'] ?? 'unspecified',
                count(array_filter($extracted['skills'], fn ($s) => $s['category'] === 'mandatory')),
                count(array_filter($extracted['skills'], fn ($s) => $s['category'] === 'preferred')),
                count($extracted['clarifying_questions'])
            ),
            'metadata' => [
                'detected_skills' => array_column($extracted['skills'], 'skill_name'),
                'clarifying_question_count' => count($extracted['clarifying_questions']),
            ],
            'confidence_score' => $extracted['confidence_score'],
            'duration_ms' => max(1, $durationMs),
            'actor_user_id' => $actor?->id,
        ]);

        return [
            'extracted' => $extracted,
            'agent_execution' => [
                'id' => $execution->id,
                'agent_key' => $execution->agent_key,
                'agent_name' => $execution->agent_name,
                'execution_mode' => $execution->execution_mode,
                'model_provider' => $execution->model_provider,
                'duration_ms' => $execution->duration_ms,
                'output_summary' => $execution->output_summary,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function deterministicExtract(string $prompt): array
    {
        $lower = mb_strtolower($prompt);

        // 1. Headcount
        $headcount = 1;
        if (preg_match('/\b(\d{1,2})\s+(?:senior\s+|junior\s+|lead\s+)?(?:java|python|react|node|php|laravel|vue|fullstack|full-stack|backend|frontend|devops|qa|data|software|cloud)?\s*(?:developers?|engineers?|architects?|designers?|analysts?|managers?|recruiters?|specialists?|consultants?|people|guys|hires?|positions?|openings?)/i', $prompt, $m)) {
            $headcount = max(1, (int) $m[1]);
        } else {
            foreach (self::NUMBER_WORDS as $word => $num) {
                if (preg_match('/\b' . $word . '\s+(?:senior\s+|junior\s+|lead\s+)?[a-z\-\s]{0,25}(?:developers?|engineers?|architects?|people|guys|hires?|positions?|openings?)/i', $lower)) {
                    $headcount = $num;
                    break;
                }
            }
        }

        // 2. Experience range
        $minExp = null;
        $maxExp = null;
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:-|to|–|—)\s*(\d+(?:\.\d+)?)\s*(?:\+?\s*)?(?:yrs?|years?)/i', $prompt, $m)) {
            $minExp = (float) $m[1];
            $maxExp = (float) $m[2];
        } elseif (preg_match('/(\d+(?:\.\d+)?)\s*\+?\s*(?:yrs?|years?)/i', $prompt, $m)) {
            $minExp = (float) $m[1];
            $maxExp = $minExp + 3.0;
        }

        // 3. Location & Work Mode
        $location = null;
        foreach (self::KNOWN_LOCATIONS as $city) {
            if (preg_match('/\b' . preg_quote(mb_strtolower($city), '/') . '\b/i', $lower)) {
                $location = $city === 'Bangalore' ? 'Bengaluru' : ($city === 'Gurgaon' ? 'Gurugram' : $city);
                break;
            }
        }

        $workMode = 'hybrid';
        if (str_contains($lower, 'remote')) {
            $workMode = 'remote';
        } elseif (str_contains($lower, 'onsite') || str_contains($lower, 'on-site') || str_contains($lower, 'work from office')) {
            $workMode = 'onsite';
        }

        // 4. Skills extraction (mandatory explicitly mentioned + domain-aware preferred suggestions)
        $skills = [];
        $foundNames = [];
        foreach (self::SKILL_CATALOG as $needle => $meta) {
            if (str_contains($lower, $needle)) {
                $foundNames[$meta['name']] = true;
                $skills[] = [
                    'skill_name' => $meta['name'],
                    'category' => 'mandatory',
                    'weight' => 30,
                    'min_years' => $minExp ? max(1.0, round($minExp * 0.6, 1)) : 2.0,
                    'synonyms' => $meta['synonyms'],
                ];
            }
        }

        // Suggest sensible preferred skills for Java/Spring Boot backend roles
        if (isset($foundNames['Java']) || isset($foundNames['Spring Boot'])) {
            foreach (['SQL', 'Docker', 'AWS', 'Kafka', 'REST APIs'] as $suggested) {
                if (! isset($foundNames[$suggested])) {
                    $catalogItem = collect(self::SKILL_CATALOG)->firstWhere('name', $suggested);
                    $skills[] = [
                        'skill_name' => $suggested,
                        'category' => 'preferred',
                        'weight' => 10,
                        'min_years' => null,
                        'synonyms' => $catalogItem['synonyms'] ?? [],
                    ];
                }
            }
        }

        // Normalize mandatory weights cleanly
        $mandatoryCount = count(array_filter($skills, fn ($s) => $s['category'] === 'mandatory'));
        if ($mandatoryCount > 0) {
            $eachWeight = (int) floor(70 / $mandatoryCount);
            foreach ($skills as &$s) {
                if ($s['category'] === 'mandatory') {
                    $s['weight'] = max(10, $eachWeight);
                }
            }
            unset($s);
        }

        // 5. Role Title & Family
        $roleFamily = 'Engineering';
        $title = 'Software Engineer';
        if (isset($foundNames['Java'])) {
            $prefix = ($minExp !== null && $minExp >= 4) ? 'Senior ' : '';
            $title = $prefix . 'Java Backend Developer';
            if (isset($foundNames['Spring Boot']) && isset($foundNames['Microservices'])) {
                $title = $prefix . 'Java Developer (Spring Boot & Microservices)';
            }
        } elseif (isset($foundNames['Python'])) {
            $title = 'Python Backend Developer';
        } elseif (isset($foundNames['React'])) {
            $title = 'Frontend React Developer';
        } elseif (isset($foundNames['Laravel'])) {
            $title = 'Laravel Full-Stack Developer';
        } elseif (str_contains($lower, 'hr') || str_contains($lower, 'recruiter')) {
            $title = 'HR Operations Specialist';
            $roleFamily = 'Human Resources';
        }

        // 6. Clarifying questions for genuinely missing information
        $clarifyingQuestions = [];
        if (! preg_match('/\b(?:lpa|ctc|salary|budget|inr|usd|\$|₹)\b/i', $prompt)) {
            $clarifyingQuestions[] = [
                'key' => 'budget_range',
                'question' => 'What is the approved annual CTC / compensation band (e.g., 16–24 LPA INR)?',
                'required' => false,
                'suggested_options' => ['12–18 LPA', '18–26 LPA', '26–35 LPA', 'Market benchmark'],
            ];
        }
        if (! preg_match('/\b(?:notice|immediate|joining|30 days|60 days)\b/i', $prompt)) {
            $clarifyingQuestions[] = [
                'key' => 'notice_period',
                'question' => 'What maximum notice period is acceptable for these hires?',
                'required' => false,
                'suggested_options' => ['Immediate – 15 days', 'Up to 30 days', 'Up to 60 days'],
            ];
        }
        if ($location === null) {
            $clarifyingQuestions[] = [
                'key' => 'location',
                'question' => 'Which primary city or work mode (Onsite / Hybrid / Remote) should sourcing target?',
                'required' => true,
                'suggested_options' => ['Hyderabad (Hybrid)', 'Bengaluru (Hybrid)', 'Remote India'],
            ];
        }
        if (! preg_match('/\b(?:hybrid|remote|onsite|on-site)\b/i', $prompt)) {
            $clarifyingQuestions[] = [
                'key' => 'work_mode',
                'question' => 'Is this role Onsite, Hybrid, or Remote?',
                'required' => false,
                'suggested_options' => ['Hybrid (3 days/week)', 'Onsite', 'Remote'],
            ];
        }

        $summary = sprintf(
            'Hire %d %s%s%s.',
            $headcount,
            $title,
            ($minExp !== null && $maxExp !== null) ? " with {$minExp}–{$maxExp} years of experience" : '',
            $location ? " based in {$location}" : ''
        );

        return [
            'title' => $title,
            'role_family' => $roleFamily,
            'summary' => $summary,
            'headcount' => $headcount,
            'min_experience_years' => $minExp,
            'max_experience_years' => $maxExp,
            'location' => $location,
            'work_mode' => $workMode,
            'employment_type' => 'full_time',
            'currency' => 'INR',
            'priority' => $headcount >= 3 ? 'high' : 'medium',
            'skills' => $skills,
            'clarifying_questions' => $clarifyingQuestions,
            'confidence_score' => count($skills) > 0 ? 0.91 : 0.72,
        ];
    }

    /**
     * Optional schema-validated Gemini call when tenant configured an API key.
     *
     * @return array<string, mixed>|null
     */
    private function tryGeminiExtraction(string $apiKey, string $model, string $prompt): ?array
    {
        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
            $instruction = "Extract structured hiring requirement JSON from this recruiter prompt. Return ONLY raw JSON with keys: title (string), summary (string), headcount (int), min_experience_years (number|null), max_experience_years (number|null), location (string|null), work_mode (onsite|hybrid|remote). Prompt: {$prompt}";

            $response = Http::timeout(6)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-goog-api-key' => $apiKey,
                ])
                ->post($url, [
                    'contents' => [['parts' => [['text' => $instruction]]]],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $text = (string) ($response->json()['candidates'][0]['content']['parts'][0]['text'] ?? '');
            $text = trim(preg_replace('/^```json|```$/m', '', $text) ?? '');
            $decoded = json_decode($text, true);

            if (! is_array($decoded) || empty($decoded['title'])) {
                return null;
            }

            return array_filter([
                'title' => is_string($decoded['title']) ? $decoded['title'] : null,
                'summary' => is_string($decoded['summary'] ?? null) ? $decoded['summary'] : null,
                'headcount' => isset($decoded['headcount']) ? max(1, (int) $decoded['headcount']) : null,
                'min_experience_years' => isset($decoded['min_experience_years']) ? (float) $decoded['min_experience_years'] : null,
                'max_experience_years' => isset($decoded['max_experience_years']) ? (float) $decoded['max_experience_years'] : null,
                'location' => is_string($decoded['location'] ?? null) ? $decoded['location'] : null,
                'work_mode' => in_array($decoded['work_mode'] ?? '', ['onsite', 'hybrid', 'remote'], true) ? $decoded['work_mode'] : null,
            ], fn ($v) => $v !== null);
        } catch (\Throwable) {
            return null;
        }
    }
}
