<?php

namespace App\Services\Hr;

use App\Models\HrAgentExecution;
use App\Models\HrHiringRequirement;
use App\Models\HrRequirementSkill;
use App\Models\HrSourceConnection;
use App\Models\HrSourcingResult;
use App\Models\HrSourcingRun;
use App\Models\HrWorkflowDefinition;
use App\Models\Organization;
use App\Models\User;
use App\Services\Hr\Connectors\RecruitmentConnectorRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Orchestrates PRD v3.0 Vertical Slice 1:
 * Requirement Creation -> Clarification -> Mandatory HR Approval Gate ->
 * Multi-Source Execution -> Normalization & Deduplication ->
 * Explainable Weighted Matching (Missing-Field Neutral) ->
 * HR Selection -> Live Workflow & Agent Activity Timeline.
 */
class RequirementWorkflowService
{
    public function __construct(
        private readonly RequirementAnalystService $analyst,
        private readonly RecruitmentConnectorRegistry $connectorRegistry
    ) {}

    /**
     * Create a persistent hiring requirement from a natural-language prompt or structured payload.
     */
    public function createRequirement(Organization $org, User $actor, array $payload): HrHiringRequirement
    {
        return DB::transaction(function () use ($org, $actor, $payload): HrHiringRequirement {
            $rawPrompt = trim((string) ($payload['raw_prompt'] ?? ''));
            $analysis = $rawPrompt !== ''
                ? $this->analyst->analyze($org, $rawPrompt, $actor)
                : null;
            $extracted = $analysis['extracted'] ?? [];

            $nextSeq = HrHiringRequirement::query()
                ->where('organization_id', $org->id)
                ->count() + 1001;
            $code = 'HR-REQ-' . $nextSeq;

            $clarifyingQuestions = $payload['clarifying_questions'] ?? ($extracted['clarifying_questions'] ?? []);
            $clarificationAnswers = $payload['clarification_answers'] ?? [];

            $initialStatus = ! empty($clarifyingQuestions) && empty($clarificationAnswers)
                ? HrHiringRequirement::STATUS_CLARIFICATION
                : HrHiringRequirement::STATUS_AWAITING_APPROVAL;

            $workflowDef = null;
            if (! empty($payload['workflow_definition_id'])) {
                $workflowDef = HrWorkflowDefinition::query()
                    ->where('organization_id', $org->id)
                    ->find($payload['workflow_definition_id']);
            }
            $stepsSnapshot = $payload['workflow_steps_snapshot'] ?? ($workflowDef?->steps_json ?: null);

            $requirement = HrHiringRequirement::query()->create([
                'organization_id' => $org->id,
                'department_id' => $payload['department_id'] ?? null,
                'consultancy_client_id' => $payload['consultancy_client_id'] ?? null,
                'workflow_definition_id' => $workflowDef?->id,
                'requirement_code' => $code,
                'title' => $payload['title'] ?? ($extracted['title'] ?? 'Untitled Hiring Requirement'),
                'role_family' => $payload['role_family'] ?? ($extracted['role_family'] ?? 'Engineering'),
                'raw_prompt' => $rawPrompt !== '' ? $rawPrompt : null,
                'summary' => $payload['summary'] ?? ($extracted['summary'] ?? null),
                'headcount' => max(1, (int) ($payload['headcount'] ?? ($extracted['headcount'] ?? 1))),
                'min_experience_years' => array_key_exists('min_experience_years', $payload)
                    ? $payload['min_experience_years']
                    : ($extracted['min_experience_years'] ?? null),
                'max_experience_years' => array_key_exists('max_experience_years', $payload)
                    ? $payload['max_experience_years']
                    : ($extracted['max_experience_years'] ?? null),
                'location' => $payload['location'] ?? ($extracted['location'] ?? null),
                'work_mode' => $payload['work_mode'] ?? ($extracted['work_mode'] ?? 'hybrid'),
                'employment_type' => $payload['employment_type'] ?? 'full_time',
                'currency' => $payload['currency'] ?? 'INR',
                'salary_min' => $payload['salary_min'] ?? null,
                'salary_max' => $payload['salary_max'] ?? null,
                'notice_period_preference' => $payload['notice_period_preference'] ?? null,
                'priority' => $payload['priority'] ?? ($extracted['priority'] ?? 'high'),
                'status' => $initialStatus,
                'clarifying_questions' => $clarifyingQuestions,
                'clarification_answers' => $clarificationAnswers,
                'ai_extraction_meta' => $analysis['agent_execution'] ?? null,
                'workflow_steps_snapshot' => $stepsSnapshot,
                'created_by' => $actor->id,
            ]);

            if (! empty($analysis['agent_execution']['id'])) {
                HrAgentExecution::query()
                    ->where('id', $analysis['agent_execution']['id'])
                    ->update(['requirement_id' => $requirement->id]);
            }

            $skillsInput = $payload['skills'] ?? ($extracted['skills'] ?? []);
            $this->syncSkills($requirement, $skillsInput);

            $this->connectorRegistry->ensureDefaultConnections($org);

            return $requirement->load(['skills', 'workflowDefinition:id,name,category', 'creator:id,name', 'approver:id,name']);
        });
    }

    /**
     * Replace editable skills & weights for a requirement.
     *
     * @param array<int, array<string, mixed>> $skills
     */
    public function syncSkills(HrHiringRequirement $requirement, array $skills): HrHiringRequirement
    {
        DB::transaction(function () use ($requirement, $skills): void {
            $requirement->skills()->delete();

            foreach ($skills as $skill) {
                $name = trim((string) ($skill['skill_name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                HrRequirementSkill::query()->create([
                    'organization_id' => $requirement->organization_id,
                    'requirement_id' => $requirement->id,
                    'skill_name' => $name,
                    'category' => in_array($skill['category'] ?? 'mandatory', ['mandatory', 'preferred'], true)
                        ? ($skill['category'] ?? 'mandatory')
                        : 'mandatory',
                    'weight' => max(1, min(100, (int) ($skill['weight'] ?? 20))),
                    'min_years' => isset($skill['min_years']) && $skill['min_years'] !== '' ? (float) $skill['min_years'] : null,
                    'synonyms' => is_array($skill['synonyms'] ?? null) ? array_values($skill['synonyms']) : [],
                ]);
            }
        });

        return $requirement->fresh(['skills', 'creator:id,name', 'approver:id,name']);
    }

    /**
     * Save HR answers to clarifying questions and advance requirement to awaiting_approval.
     */
    public function submitClarifications(HrHiringRequirement $requirement, array $answers, array $updates = []): HrHiringRequirement
    {
        $merged = array_merge($requirement->clarification_answers ?? [], $answers);

        $requirement->fill(array_filter([
            'location' => $updates['location'] ?? null,
            'work_mode' => $updates['work_mode'] ?? null,
            'salary_min' => $updates['salary_min'] ?? null,
            'salary_max' => $updates['salary_max'] ?? null,
            'notice_period_preference' => $updates['notice_period_preference'] ?? null,
        ], fn ($v) => $v !== null));

        $requirement->clarification_answers = $merged;
        if (in_array($requirement->status, [HrHiringRequirement::STATUS_DRAFT, HrHiringRequirement::STATUS_CLARIFICATION], true)) {
            $requirement->status = HrHiringRequirement::STATUS_AWAITING_APPROVAL;
        }
        $requirement->save();

        return $requirement->fresh(['skills', 'creator:id,name', 'approver:id,name']);
    }

    /**
     * Mandatory HR Approval Gate before any sourcing connector can execute.
     */
    public function approveRequirement(HrHiringRequirement $requirement, User $approver, ?string $notes = null): HrHiringRequirement
    {
        if ($requirement->skills()->count() === 0) {
            throw ValidationException::withMessages([
                'skills' => ['At least one skill criterion is required before approving this requirement for sourcing.'],
            ]);
        }

        $requirement->update([
            'status' => HrHiringRequirement::STATUS_READY_TO_SOURCE,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ]);

        HrAgentExecution::query()->create([
            'organization_id' => $requirement->organization_id,
            'requirement_id' => $requirement->id,
            'agent_key' => 'governance_gate',
            'agent_name' => 'HR Approval Gate',
            'action' => 'approve_requirement_for_sourcing',
            'model_provider' => 'human_governance',
            'execution_mode' => 'rule_engine',
            'status' => 'completed',
            'input_summary' => "Requirement {$requirement->requirement_code} submitted for approval.",
            'output_summary' => "Approved by {$approver->name}. Status transitioned to ready_to_source.",
            'duration_ms' => 1,
            'actor_user_id' => $approver->id,
        ]);

        return $requirement->fresh(['skills', 'creator:id,name', 'approver:id,name']);
    }

    /**
     * Execute selected recruitment connectors against an approved requirement:
     * Fetch -> Normalize -> Deduplicate -> Explainable Weighted Match -> Persist.
     *
     * @param array<int, string> $sourceConnectionIds
     */
    public function runSourcing(HrHiringRequirement $requirement, User $actor, array $sourceConnectionIds): HrSourcingRun
    {
        if (! $requirement->isApprovedForSourcing()) {
            throw ValidationException::withMessages([
                'status' => ['HR must approve this requirement before executing candidate sourcing.'],
            ]);
        }

        $connections = HrSourceConnection::query()
            ->where('organization_id', $requirement->organization_id)
            ->whereIn('id', $sourceConnectionIds)
            ->get();

        if ($connections->isEmpty()) {
            throw ValidationException::withMessages([
                'source_connection_ids' => ['Select at least one active source connection to run sourcing.'],
            ]);
        }

        $activeConnections = $connections->filter(fn (HrSourceConnection $c) => $c->status === HrSourceConnection::STATUS_ACTIVE);
        if ($activeConnections->isEmpty()) {
            throw ValidationException::withMessages([
                'source_connection_ids' => ['Selected source connections are not configured/active. Configure credentials or select an active connector.'],
            ]);
        }

        $skills = $requirement->skills()->get();

        return DB::transaction(function () use ($requirement, $actor, $activeConnections, $skills): HrSourcingRun {
            $requirement->update(['status' => HrHiringRequirement::STATUS_SOURCING]);

            $run = HrSourcingRun::query()->create([
                'organization_id' => $requirement->organization_id,
                'requirement_id' => $requirement->id,
                'triggered_by' => $actor->id,
                'status' => 'running',
                'selected_source_ids' => $activeConnections->pluck('id')->all(),
                'started_at' => now(),
            ]);

            $sourcingStarted = microtime(true);
            $rawRecords = [];
            $sourceSummary = [];

            foreach ($activeConnections as $connection) {
                $connector = $this->connectorRegistry->resolve($connection->provider_key, $connection);
                if (! $connector) {
                    $sourceSummary[] = [
                        'connection_id' => $connection->id,
                        'display_name' => $connection->display_name,
                        'is_demo' => $connection->is_demo,
                        'fetched' => 0,
                        'note' => 'No active adapter registered.',
                    ];
                    continue;
                }

                $fetched = $connector->search($connection, $requirement, $skills);
                $sourceSummary[] = [
                    'connection_id' => $connection->id,
                    'provider_key' => $connection->provider_key,
                    'display_name' => $connection->display_name,
                    'is_demo' => $connection->is_demo,
                    'fetched' => count($fetched),
                ];

                foreach ($fetched as $record) {
                    $rawRecords[] = [
                        'connection' => $connection,
                        'record' => $record,
                    ];
                }
            }

            // Log Sourcing Orchestrator Agent
            HrAgentExecution::query()->create([
                'organization_id' => $requirement->organization_id,
                'requirement_id' => $requirement->id,
                'sourcing_run_id' => $run->id,
                'agent_key' => 'sourcing_orchestrator',
                'agent_name' => 'Sourcing Orchestrator Agent',
                'action' => 'execute_source_connectors',
                'model_provider' => 'connector_pipeline_v3',
                'execution_mode' => 'rule_engine',
                'status' => 'completed',
                'input_summary' => sprintf('Executed %d source connection(s) for %s.', $activeConnections->count(), $requirement->requirement_code),
                'output_summary' => sprintf('Fetched %d raw candidate profiles across selected sources.', count($rawRecords)),
                'metadata' => ['sources' => $sourceSummary],
                'duration_ms' => max(1, (int) round((microtime(true) - $sourcingStarted) * 1000)),
                'actor_user_id' => $actor->id,
            ]);

            // Normalize, Deduplicate & Explainable Match
            $matchStarted = microtime(true);
            $seenByDedupeKey = HrSourcingResult::query()
                ->where('requirement_id', $requirement->id)
                ->where('is_duplicate', false)
                ->pluck('id', 'dedupe_key')
                ->all();

            $duplicatesMerged = 0;
            $normalizedCount = 0;
            $highMatchCount = 0;

            foreach ($rawRecords as $item) {
                /** @var HrSourceConnection $connection */
                $connection = $item['connection'];
                $rec = $item['record'];

                $email = isset($rec['candidate_email']) ? mb_strtolower(trim((string) $rec['candidate_email'])) : null;
                $phone = isset($rec['candidate_phone']) ? preg_replace('/\D+/', '', (string) $rec['candidate_phone']) : null;
                $dedupeKey = $email ?: ($phone ?: ('ext:' . ($rec['external_ref'] ?? uniqid('cand_', true))));

                $isDuplicate = isset($seenByDedupeKey[$dedupeKey]);
                $duplicateOfId = $isDuplicate ? $seenByDedupeKey[$dedupeKey] : null;

                $evaluation = $this->evaluateCandidateMatch($requirement, $skills, $rec);

                $result = HrSourcingResult::query()->create([
                    'organization_id' => $requirement->organization_id,
                    'requirement_id' => $requirement->id,
                    'sourcing_run_id' => $run->id,
                    'source_connection_id' => $connection->id,
                    'candidate_id' => $rec['candidate_id'] ?? null,
                    'external_ref' => $rec['external_ref'] ?? null,
                    'dedupe_key' => $dedupeKey,
                    'is_duplicate' => $isDuplicate,
                    'duplicate_of_result_id' => $duplicateOfId,
                    'candidate_name' => (string) ($rec['candidate_name'] ?? 'Unknown Candidate'),
                    'candidate_email' => $email ?: null,
                    'candidate_phone' => $rec['candidate_phone'] ?? null,
                    'current_title' => $rec['current_title'] ?? null,
                    'current_company' => $rec['current_company'] ?? null,
                    'location' => $rec['location'] ?? null,
                    'experience_years' => isset($rec['experience_years']) ? (float) $rec['experience_years'] : null,
                    'notice_period' => $rec['notice_period'] ?? null,
                    'expected_ctc' => isset($rec['expected_ctc']) ? (int) $rec['expected_ctc'] : null,
                    'skills' => is_array($rec['skills'] ?? null) ? array_values($rec['skills']) : [],
                    'normalized_profile' => [
                        'source_label' => $rec['source_label'] ?? $connection->display_name,
                        'is_demo_record' => (bool) ($rec['is_demo_record'] ?? $connection->is_demo),
                        'profile_summary' => $rec['profile_summary'] ?? null,
                    ],
                    'match_score' => $evaluation['match_score'],
                    'mandatory_coverage' => $evaluation['mandatory_coverage'],
                    'preferred_coverage' => $evaluation['preferred_coverage'],
                    'match_explanation' => $evaluation['explanation'],
                    'missing_fields' => $evaluation['missing_fields'],
                    'hr_selection_status' => 'discovered',
                ]);

                if ($isDuplicate) {
                    $duplicatesMerged++;
                } else {
                    $seenByDedupeKey[$dedupeKey] = $result->id;
                    $normalizedCount++;
                    if ($evaluation['match_score'] >= 75) {
                        $highMatchCount++;
                    }
                }
            }

            // Log Deduplication & Explainable Matching Agent
            HrAgentExecution::query()->create([
                'organization_id' => $requirement->organization_id,
                'requirement_id' => $requirement->id,
                'sourcing_run_id' => $run->id,
                'agent_key' => 'explainable_matcher',
                'agent_name' => 'Candidate Normalization & Matching Agent',
                'action' => 'deduplicate_and_score_candidates',
                'model_provider' => 'aprilo_explainable_scorer_v3',
                'execution_mode' => 'rule_engine',
                'status' => 'completed',
                'input_summary' => sprintf('Normalized %d raw records against %d skill criteria.', count($rawRecords), $skills->count()),
                'output_summary' => sprintf(
                    'Produced %d unique profiles (%d duplicate(s) merged), %d high-match candidates (>=75%%). Missing profile fields disclosed neutrally.',
                    $normalizedCount,
                    $duplicatesMerged,
                    $highMatchCount
                ),
                'metadata' => [
                    'unique_profiles' => $normalizedCount,
                    'duplicates_merged' => $duplicatesMerged,
                    'high_match_count' => $highMatchCount,
                ],
                'confidence_score' => 0.96,
                'duration_ms' => max(1, (int) round((microtime(true) - $matchStarted) * 1000)),
                'actor_user_id' => $actor->id,
            ]);

            $run->update([
                'status' => 'completed',
                'source_summary' => $sourceSummary,
                'total_fetched' => count($rawRecords),
                'total_normalized' => $normalizedCount,
                'duplicates_merged' => $duplicatesMerged,
                'high_match_count' => $highMatchCount,
                'completed_at' => now(),
            ]);

            $requirement->update(['status' => HrHiringRequirement::STATUS_CANDIDATE_REVIEW]);

            return $run->fresh(['results.sourceConnection']);
        });
    }

    /**
     * Explainable weighted matching.
     *
     * Key PRD v3.0 invariant:
     * - Missing candidate fields (e.g., notice_period, expected_ctc, location) are
     *   disclosed transparently in `missing_fields` and NEVER penalized as negative facts.
     *
     * @param Collection<int, HrRequirementSkill> $skills
     * @param array<string, mixed> $candidate
     * @return array<string, mixed>
     */
    public function evaluateCandidateMatch(HrHiringRequirement $requirement, Collection $skills, array $candidate): array
    {
        $candidateSkillsLower = array_map(
            fn ($s) => mb_strtolower(trim((string) $s)),
            is_array($candidate['skills'] ?? null) ? $candidate['skills'] : []
        );

        $mandatorySkills = $skills->where('category', 'mandatory')->values();
        $preferredSkills = $skills->where('category', 'preferred')->values();

        $matchedMandatory = [];
        $missingMandatory = [];
        $mandatoryWeightTotal = 0;
        $mandatoryWeightEarned = 0;

        foreach ($mandatorySkills as $skill) {
            $mandatoryWeightTotal += $skill->weight;
            $matchToken = $this->matchSkillWithSynonyms($skill, $candidateSkillsLower);
            if ($matchToken !== null) {
                $mandatoryWeightEarned += $skill->weight;
                $matchedMandatory[] = [
                    'skill' => $skill->skill_name,
                    'matched_via' => $matchToken,
                    'weight' => $skill->weight,
                ];
            } else {
                $missingMandatory[] = $skill->skill_name;
            }
        }

        $matchedPreferred = [];
        $preferredWeightTotal = 0;
        $preferredWeightEarned = 0;

        foreach ($preferredSkills as $skill) {
            $preferredWeightTotal += $skill->weight;
            $matchToken = $this->matchSkillWithSynonyms($skill, $candidateSkillsLower);
            if ($matchToken !== null) {
                $preferredWeightEarned += $skill->weight;
                $matchedPreferred[] = [
                    'skill' => $skill->skill_name,
                    'matched_via' => $matchToken,
                    'weight' => $skill->weight,
                ];
            }
        }

        $mandatoryCoverage = $mandatoryWeightTotal > 0
            ? (int) round(($mandatoryWeightEarned / $mandatoryWeightTotal) * 100)
            : 100;
        $preferredCoverage = $preferredWeightTotal > 0
            ? (int) round(($preferredWeightEarned / $preferredWeightTotal) * 100)
            : 100;

        // Track missing fields neutrally (do NOT deduct score for unknown/unreported data)
        $missingFields = [];
        if ($candidate['experience_years'] === null) {
            $missingFields[] = 'experience_years';
        }
        if (empty($candidate['location'])) {
            $missingFields[] = 'location';
        }
        if (empty($candidate['notice_period'])) {
            $missingFields[] = 'notice_period';
        }
        if ($candidate['expected_ctc'] === null) {
            $missingFields[] = 'expected_ctc';
        }

        // Experience fit (only evaluated when both requirement & candidate provide experience)
        $expScore = 100;
        $expNote = 'Not specified — evaluated neutrally.';
        if ($candidate['experience_years'] !== null && ($requirement->min_experience_years !== null || $requirement->max_experience_years !== null)) {
            $exp = (float) $candidate['experience_years'];
            $min = $requirement->min_experience_years ?? 0.0;
            $max = $requirement->max_experience_years ?? 30.0;
            if ($exp >= $min && $exp <= $max) {
                $expScore = 100;
                $expNote = "{$exp} yrs fits target range ({$min}–{$max} yrs).";
            } elseif ($exp < $min) {
                $gap = $min - $exp;
                $expScore = max(20, (int) round(100 - ($gap * 25)));
                $expNote = "{$exp} yrs is below target minimum ({$min} yrs).";
            } else {
                $gap = $exp - $max;
                $expScore = max(65, (int) round(100 - ($gap * 10)));
                $expNote = "{$exp} yrs exceeds target maximum ({$max} yrs) — verify compensation alignment.";
            }
        }

        // Location fit (neutral if candidate location is unknown)
        $locationScore = 100;
        $locationNote = 'Location not specified — evaluated neutrally.';
        if (! empty($requirement->location) && ! empty($candidate['location'])) {
            $reqLoc = mb_strtolower(trim($requirement->location));
            $candLoc = mb_strtolower(trim((string) $candidate['location']));
            if (str_contains($candLoc, $reqLoc)) {
                $locationScore = 100;
                $locationNote = "Matches target location ({$candidate['location']}).";
            } else {
                $locationScore = 55;
                $locationNote = "Currently in {$candidate['location']} (target: {$requirement->location}).";
            }
        }

        // Composite weighted score: 55% mandatory skills, 15% preferred skills, 20% experience, 10% location
        $composite = (int) round(
            ($mandatoryCoverage * 0.55)
            + ($preferredCoverage * 0.15)
            + ($expScore * 0.20)
            + ($locationScore * 0.10)
        );

        return [
            'match_score' => max(0, min(100, $composite)),
            'mandatory_coverage' => $mandatoryCoverage,
            'preferred_coverage' => $preferredCoverage,
            'missing_fields' => $missingFields,
            'explanation' => [
                'matched_mandatory' => $matchedMandatory,
                'missing_mandatory' => $missingMandatory,
                'matched_preferred' => $matchedPreferred,
                'experience_fit' => ['score' => $expScore, 'note' => $expNote],
                'location_fit' => ['score' => $locationScore, 'note' => $locationNote],
                'missing_fields_policy' => 'Missing candidate attributes are disclosed neutrally and never penalized as negative facts.',
            ],
        ];
    }

    /**
     * Persist HR's explicit candidate selection decision.
     */
    public function updateCandidateSelection(
        HrHiringRequirement $requirement,
        HrSourcingResult $result,
        User $actor,
        string $selectionStatus,
        ?string $notes = null
    ): HrSourcingResult {
        if ($result->requirement_id !== $requirement->id) {
            throw ValidationException::withMessages([
                'result_id' => ['Candidate discovery result does not belong to this requirement.'],
            ]);
        }

        $result->update([
            'hr_selection_status' => $selectionStatus,
            'hr_selected_by' => $actor->id,
            'hr_selected_at' => now(),
            'hr_notes' => $notes,
        ]);

        HrAgentExecution::query()->create([
            'organization_id' => $requirement->organization_id,
            'requirement_id' => $requirement->id,
            'sourcing_run_id' => $result->sourcing_run_id,
            'agent_key' => 'hr_reviewer',
            'agent_name' => 'HR Selection Decision',
            'action' => 'candidate_selection_' . $selectionStatus,
            'model_provider' => 'human_decision',
            'execution_mode' => 'rule_engine',
            'status' => 'completed',
            'input_summary' => "Reviewed {$result->candidate_name} (match: {$result->match_score}%).",
            'output_summary' => "{$actor->name} marked {$result->candidate_name} as '{$selectionStatus}'." . ($notes ? " Note: {$notes}" : ''),
            'duration_ms' => 1,
            'actor_user_id' => $actor->id,
        ]);

        return $result->fresh(['sourceConnection', 'selectedBy:id,name']);
    }

    /**
     * Build the Live Workflow & AI Agent Activity Timeline for a requirement.
     *
     * @return array<string, mixed>
     */
    public function getWorkflowTimeline(HrHiringRequirement $requirement): array
    {
        $executions = HrAgentExecution::query()
            ->with('actor:id,name')
            ->where('requirement_id', $requirement->id)
            ->orderByDesc('created_at')
            ->get();

        $runs = HrSourcingRun::query()
            ->with('triggeredBy:id,name')
            ->where('requirement_id', $requirement->id)
            ->orderByDesc('created_at')
            ->get();

        $selectionCounts = HrSourcingResult::query()
            ->where('requirement_id', $requirement->id)
            ->where('is_duplicate', false)
            ->selectRaw('hr_selection_status, COUNT(*) as total')
            ->groupBy('hr_selection_status')
            ->pluck('total', 'hr_selection_status')
            ->all();

        return [
            'requirement_id' => $requirement->id,
            'requirement_code' => $requirement->requirement_code,
            'current_status' => $requirement->status,
            'ordered_stages' => HrHiringRequirement::ORDERED_STAGES,
            'approved_at' => $requirement->approved_at?->toIso8601String(),
            'selection_counts' => $selectionCounts,
            'sourcing_runs' => $runs,
            'activity_timeline' => $executions,
        ];
    }

    /**
     * @param array<int, string> $candidateSkillsLower
     */
    private function matchSkillWithSynonyms(HrRequirementSkill $skill, array $candidateSkillsLower): ?string
    {
        $candidates = array_merge(
            [mb_strtolower(trim($skill->skill_name))],
            array_map(fn ($s) => mb_strtolower(trim((string) $s)), $skill->synonyms ?? [])
        );

        foreach ($candidates as $needle) {
            if ($needle === '') {
                continue;
            }
            foreach ($candidateSkillsLower as $candSkill) {
                if ($candSkill === $needle || str_contains($candSkill, $needle) || str_contains($needle, $candSkill)) {
                    return $candSkill;
                }
            }
        }

        return null;
    }
}
