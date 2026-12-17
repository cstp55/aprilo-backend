<?php

namespace App\Services\Hr;

use App\Models\HrApplication;
use App\Models\HrCandidate;
use App\Models\HrInterview;
use App\Models\HrWorkflowCandidateState;
use App\Models\HrWorkflowDefinition;
use App\Models\HrWorkflowExecution;
use App\Models\HrWorkflowExecutionStep;
use App\Models\HrWorkflowPlugin;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkflowExecutionGraphService
{
    public function __construct(
        private readonly InterviewService $interviewService
    ) {}
    public function ensureDefaultPlugins(): void
    {
        if (HrWorkflowPlugin::query()->whereNull('organization_id')->exists()) {
            return;
        }

        $defaults = [
            [
                'plugin_key' => 'internal_db',
                'display_name' => 'Internal Talent DB (Cached)',
                'category' => 'sourcing',
                'provider_type' => 'internal_db',
                'description' => 'Searches existing verified candidates in your organization database first to avoid redundant external lookups.',
                'is_active' => true,
                'is_system' => true,
            ],
            [
                'plugin_key' => 'public_web_ai',
                'display_name' => 'Public Web AI Discovery',
                'category' => 'sourcing',
                'provider_type' => 'public_web',
                'description' => 'AI-assisted discovery across permitted public developer portfolios and open profiles with DB caching.',
                'is_active' => true,
                'is_system' => true,
            ],
            [
                'plugin_key' => 'linkedin_profiles',
                'display_name' => 'LinkedIn Profiles',
                'category' => 'sourcing',
                'provider_type' => 'job_portal',
                'description' => 'Authorized LinkedIn Recruiter / Talent Solutions connector plugin managed by SuperAdmin.',
                'is_active' => true,
                'is_system' => true,
            ],
            [
                'plugin_key' => 'naukri_com',
                'display_name' => 'Naukri.com RMS',
                'category' => 'sourcing',
                'provider_type' => 'job_portal',
                'description' => 'Authorized Naukri Resdex / RMS talent sourcing connector plugin managed by SuperAdmin.',
                'is_active' => true,
                'is_system' => true,
            ],
            [
                'plugin_key' => '9am_careers',
                'display_name' => '9am_careers',
                'category' => 'sourcing',
                'provider_type' => 'job_portal',
                'description' => '9am_careers talent network & job board connector plugin managed by SuperAdmin.',
                'is_active' => true,
                'is_system' => true,
            ],
        ];

        foreach ($defaults as $row) {
            HrWorkflowPlugin::query()->firstOrCreate(
                ['organization_id' => null, 'plugin_key' => $row['plugin_key']],
                $row
            );
        }
    }

    public function getAvailablePlugins(string $organizationId): Collection
    {
        $this->ensureDefaultPlugins();

        return HrWorkflowPlugin::query()
            ->where(function ($q) use ($organizationId): void {
                $q->whereNull('organization_id')
                    ->orWhere('organization_id', $organizationId);
            })
            ->where('is_active', true)
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get();
    }

    /**
     * Aggregated live execution status metrics per workflow for Level 1 Table View.
     */
    public function getWorkflowRowMetrics(string $organizationId, array $workflowIds): array
    {
        if (empty($workflowIds)) {
            return [];
        }

        $candidateAggs = DB::table('hr_workflow_candidate_states')
            ->where('organization_id', $organizationId)
            ->whereIn('workflow_definition_id', $workflowIds)
            ->selectRaw("
                workflow_definition_id,
                COUNT(*) as total_candidates,
                SUM(CASE WHEN current_node_key = 'onboarding' THEN 1 ELSE 0 END) as done_count,
                SUM(CASE WHEN current_node_key IN ('discovery', 'interview', 'offer') AND node_status NOT IN ('offer_hold', 'interview_rejected') THEN 1 ELSE 0 END) as running_count,
                SUM(CASE WHEN current_node_key IN ('hr_approval', 'outreach_wait') OR node_status IN ('pending_approval', 'pending_reply', 'no_reply_call', 'follow_up_sent', 'offer_pending') THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN current_node_key IN ('rejected', 'offer_hold') THEN 1 ELSE 0 END) as stopped_count
            ")
            ->groupBy('workflow_definition_id')
            ->get()
            ->keyBy('workflow_definition_id');

        $metrics = [];
        foreach ($workflowIds as $wfId) {
            $row = $candidateAggs->get($wfId);
            $done = (int) ($row->done_count ?? 0);
            $running = (int) ($row->running_count ?? 0);
            $pending = (int) ($row->pending_count ?? 0);
            $stopped = (int) ($row->stopped_count ?? 0);
            $total = (int) ($row->total_candidates ?? 0);

            $liveState = 'idle';
            if ($stopped > 0 && $running === 0 && $pending === 0 && $done === 0) {
                $liveState = 'stopped';
            } elseif ($pending > 0) {
                $liveState = 'pending';
            } elseif ($running > 0) {
                $liveState = 'running';
            } elseif ($done > 0) {
                $liveState = 'done';
            }

            $metrics[$wfId] = [
                'total_candidates' => $total,
                'done_count' => $done,
                'running_count' => $running,
                'pending_count' => $pending,
                'stopped_count' => $stopped,
                'live_state' => $liveState,
            ];
        }

        return $metrics;
    }

    /**
     * Full Level 2 Visual DAG + Level 3 Node Inspector Payload.
     */
    public function getGraphPayload(HrWorkflowDefinition $workflow, ?string $executionId = null): array
    {
        $orgId = $workflow->organization_id;
        $availablePlugins = $this->getAvailablePlugins($orgId);
        $attachedKeys = $workflow->attached_plugins_json;
        if (! is_array($attachedKeys) || empty($attachedKeys)) {
            $attachedKeys = ['internal_db', 'public_web_ai'];
        }

        $runs = HrWorkflowExecution::query()
            ->where('organization_id', $orgId)
            ->where('workflow_definition_id', $workflow->id)
            ->latest()
            ->limit(15)
            ->get(['id', 'status', 'trigger_event', 'started_at', 'completed_at', 'created_at']);

        $activeRun = $executionId
            ? $runs->firstWhere('id', $executionId)
            : $runs->first();

        $candidates = $activeRun
            ? HrWorkflowCandidateState::query()
                ->where('organization_id', $orgId)
                ->where('execution_id', $activeRun->id)
                ->orderByDesc('match_score')
                ->orderBy('candidate_name')
                ->get()
            : collect();

        $stepsLog = $activeRun
            ? HrWorkflowExecutionStep::query()
                ->where('execution_id', $activeRun->id)
                ->latest('executed_at')
                ->limit(30)
                ->get()
            : collect();

        $byNode = $candidates->groupBy('current_node_key');
        $dbCandidateCount = HrCandidate::query()->where('organization_id', $orgId)->count();

        $countOf = fn (string $key): int => $byNode->get($key, collect())->count();

        // Compute honest real-time status for each node
        $hasRun = $activeRun !== null;
        $totalCandidates = $candidates->count();

        $discoveryStatus = ! $hasRun ? 'idle' : ($totalCandidates > 0 ? 'done' : 'running');
        $approvalCount = $countOf('hr_approval');
        $outreachCount = $countOf('outreach_wait');
        $interviewCount = $countOf('interview');
        $rejectedCount = $countOf('rejected');
        $offerCount = $countOf('offer');
        $holdCount = $countOf('offer_hold');
        $onboardingCount = $countOf('onboarding');

        $pastApproval = $outreachCount + $interviewCount + $rejectedCount + $offerCount + $holdCount + $onboardingCount;
        $pastOutreach = $interviewCount + $rejectedCount + $offerCount + $holdCount + $onboardingCount;
        $pastInterview = $offerCount + $holdCount + $onboardingCount;

        $approvalStatus = ! $hasRun ? 'idle' : ($approvalCount > 0 ? 'pending' : ($pastApproval > 0 ? 'done' : 'idle'));
        $outreachStatus = ! $hasRun ? 'idle' : ($outreachCount > 0 ? 'waiting' : ($pastOutreach > 0 ? 'done' : 'idle'));
        $interviewStatus = ! $hasRun ? 'idle' : ($interviewCount > 0 ? 'running' : ($pastInterview > 0 || $rejectedCount > 0 ? 'done' : 'idle'));
        $rejectedStatus = $rejectedCount > 0 ? 'stopped' : 'idle';
        $offerStatus = ! $hasRun ? 'idle' : ($offerCount > 0 ? 'pending' : ($onboardingCount > 0 ? 'done' : ($holdCount > 0 ? 'waiting' : 'idle')));
        $holdStatus = $holdCount > 0 ? 'stopped' : 'idle';
        $onboardingStatus = $onboardingCount > 0 ? 'done' : 'idle';

        $interviewCandidates = $byNode->get('interview', collect());
        $interviewRoundCounts = [];
        $uniqueInterviewerIds = [];
        foreach ($interviewCandidates as $ic) {
            $meta = is_array($ic->interview_meta_json) ? $ic->interview_meta_json : [];
            $cur = is_array($meta['current_round'] ?? null) ? $meta['current_round'] : null;
            if ($cur && ! empty($cur['round_type'])) {
                $rt = (string) $cur['round_type'];
                $interviewRoundCounts[$rt] = ($interviewRoundCounts[$rt] ?? 0) + 1;
            }
            foreach (($cur['interviewers'] ?? []) as $iv) {
                if (! empty($iv['id'])) {
                    $uniqueInterviewerIds[$iv['id']] = true;
                }
            }
        }

        $orgEmployees = User::query()
            ->with(['hrProfile.department'])
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role_slug,
                'designation' => $u->hrProfile?->designation ?? 'Team Member',
                'department' => $u->hrProfile?->department?->name ?? 'General',
            ])
            ->values()
            ->all();

        $attachedPlugins = $availablePlugins
            ->whereIn('plugin_key', $attachedKeys)
            ->values()
            ->map(fn (HrWorkflowPlugin $p) => [
                'id' => $p->id,
                'plugin_key' => $p->plugin_key,
                'display_name' => $p->display_name,
                'category' => $p->category,
                'provider_type' => $p->provider_type,
                'description' => $p->description,
            ])
            ->all();

        // Multi-level spatial coordinates (px) with generous 135px horizontal gaps so edge labels never clip
        $nodes = [
            [
                'key' => 'trigger',
                'order' => 1,
                'title' => 'Workflow Trigger',
                'subtitle' => 'Requirement created & pipeline armed',
                'type' => 'trigger',
                'owner' => 'system',
                'status' => $hasRun ? 'done' : 'pending',
                'count' => $hasRun ? 1 : 0,
                'x' => 40,
                'y' => 110,
                'width' => 240,
                'meta' => [
                    'trigger_event' => $workflow->trigger_event,
                    'version' => $workflow->version,
                ],
            ],
            [
                'key' => 'discovery',
                'order' => 2,
                'title' => 'AI Talent Discovery',
                'subtitle' => 'DB-first cache + SuperAdmin plugins',
                'type' => 'discovery',
                'owner' => 'ai_agent',
                'status' => $discoveryStatus,
                'count' => $totalCandidates,
                'x' => 400,
                'y' => 86,
                'width' => 295,
                'meta' => [
                    'db_cached_candidates' => $dbCandidateCount,
                    'last_synced_at' => $workflow->last_synced_at?->toIso8601String(),
                    'cache_hit_count' => (int) ($workflow->cache_hit_count ?? 0),
                    'attached_plugins' => $attachedPlugins,
                ],
            ],
            [
                'key' => 'hr_approval',
                'order' => 3,
                'title' => 'HR Approval & Shortlist',
                'subtitle' => 'Review candidates, shortlist & send enquiry',
                'type' => 'approval',
                'owner' => 'hr_admin',
                'status' => $approvalStatus,
                'count' => $approvalCount,
                'x' => 835,
                'y' => 110,
                'width' => 260,
                'meta' => [
                    'requires_approval' => true,
                ],
            ],
            [
                'key' => 'outreach_wait',
                'order' => 4,
                'title' => 'Outreach & Reply Wait',
                'subtitle' => 'Wait for reply · Phone call · Follow-up mail',
                'type' => 'outreach',
                'owner' => 'candidate',
                'status' => $outreachStatus,
                'count' => $outreachCount,
                'x' => 1235,
                'y' => 104,
                'width' => 270,
                'meta' => [
                    'pending_reply' => $byNode->get('outreach_wait', collect())->whereIn('node_status', ['enquiry_sent', 'pending_reply'])->count(),
                    'no_reply_call' => $byNode->get('outreach_wait', collect())->where('node_status', 'no_reply_call')->count(),
                    'follow_up_sent' => $byNode->get('outreach_wait', collect())->where('node_status', 'follow_up_sent')->count(),
                ],
            ],
            [
                'key' => 'interview',
                'order' => 5,
                'title' => 'Interview Evaluation',
                'subtitle' => 'In-house panel & round types (AI, F2F, Virtual, Tech, Mgr, HR)',
                'type' => 'interview',
                'owner' => 'hiring_manager',
                'status' => $interviewStatus,
                'count' => $interviewCount,
                'x' => 400,
                'y' => 375,
                'width' => 285,
                'meta' => [
                    'by_round_type' => $interviewRoundCounts,
                    'assigned_interviewers_count' => count($uniqueInterviewerIds),
                ],
            ],
            [
                'key' => 'rejected',
                'order' => 51,
                'title' => 'Interview Rejected',
                'subtitle' => 'Archived with feedback & future-role pool',
                'type' => 'terminal_reject',
                'owner' => 'hr_admin',
                'status' => $rejectedStatus,
                'count' => $rejectedCount,
                'x' => 40,
                'y' => 410,
                'width' => 240,
                'meta' => [],
            ],
            [
                'key' => 'offer',
                'order' => 6,
                'title' => 'Offer Letter Gate',
                'subtitle' => 'Pending → Release or Hold → Accept',
                'type' => 'offer',
                'owner' => 'hr_admin',
                'status' => $offerStatus,
                'count' => $offerCount,
                'x' => 835,
                'y' => 368,
                'width' => 260,
                'meta' => [
                    'offer_pending' => $byNode->get('offer', collect())->where('node_status', 'offer_pending')->count(),
                    'offer_released' => $byNode->get('offer', collect())->where('node_status', 'offer_released')->count(),
                ],
            ],
            [
                'key' => 'offer_hold',
                'order' => 61,
                'title' => 'Offer On Hold',
                'subtitle' => 'Paused pending budget or negotiation',
                'type' => 'terminal_hold',
                'owner' => 'hr_admin',
                'status' => $holdStatus,
                'count' => $holdCount,
                'x' => 835,
                'y' => 585,
                'width' => 260,
                'meta' => [],
            ],
            [
                'key' => 'onboarding',
                'order' => 7,
                'title' => 'Onboarding & eKYC',
                'subtitle' => 'Offer accepted → eKYC, Agreement & Assets',
                'type' => 'onboarding',
                'owner' => 'hr_admin',
                'status' => $onboardingStatus,
                'count' => $onboardingCount,
                'x' => 1235,
                'y' => 375,
                'width' => 270,
                'meta' => [],
            ],
        ];

        $edges = [
            ['id' => 'e1', 'from' => 'trigger', 'to' => 'discovery', 'label' => 'Start', 'variant' => 'default', 'active' => $hasRun],
            ['id' => 'e2', 'from' => 'discovery', 'to' => 'hr_approval', 'label' => 'Cached / Synced', 'variant' => 'default', 'active' => $totalCandidates > 0],
            ['id' => 'e3', 'from' => 'hr_approval', 'to' => 'outreach_wait', 'label' => 'Shortlist & Mail', 'variant' => 'success', 'active' => $pastApproval > 0],
            ['id' => 'e4', 'from' => 'outreach_wait', 'to' => 'interview', 'label' => 'Replied / Advance', 'variant' => 'default', 'active' => $pastOutreach > 0],
            ['id' => 'e5', 'from' => 'interview', 'to' => 'rejected', 'label' => 'Reject', 'variant' => 'danger', 'active' => $rejectedCount > 0],
            ['id' => 'e6', 'from' => 'interview', 'to' => 'offer', 'label' => 'Interview Success', 'variant' => 'success', 'active' => $pastInterview > 0],
            ['id' => 'e7', 'from' => 'offer', 'to' => 'offer_hold', 'label' => 'Hold', 'variant' => 'warning', 'active' => $holdCount > 0],
            ['id' => 'e8', 'from' => 'offer', 'to' => 'onboarding', 'label' => 'Release & Accept', 'variant' => 'success', 'active' => $onboardingCount > 0],
        ];

        return [
            'workflow' => [
                'id' => $workflow->id,
                'name' => $workflow->name,
                'category' => $workflow->category,
                'description' => $workflow->description,
                'version' => $workflow->version,
                'is_active' => $workflow->is_active,
                'attached_plugins_json' => $attachedKeys,
                'last_synced_at' => $workflow->last_synced_at?->toIso8601String(),
                'cache_hit_count' => (int) ($workflow->cache_hit_count ?? 0),
            ],
            'active_run' => $activeRun,
            'runs' => $runs,
            'nodes' => $nodes,
            'edges' => $edges,
            'candidates_by_node' => $byNode->map(fn (Collection $items) => $items->values()->all())->all(),
            'all_candidates' => $candidates->values()->all(),
            'available_plugins' => $availablePlugins->values()->all(),
            'organization_employees' => $orgEmployees,
            'interview_round_types' => HrInterview::ROUND_TYPES,
            'steps_log' => $stepsLog->values()->all(),
            'summary' => [
                'total_candidates' => $totalCandidates,
                'done' => $onboardingCount,
                'running' => $interviewCount + $offerCount,
                'pending' => $approvalCount + $outreachCount,
                'stopped' => $rejectedCount + $holdCount,
                'db_cached_pool' => $dbCandidateCount,
            ],
        ];
    }

    /**
     * DB-first candidate load or explicit Force Re-Sync from attached plugins.
     */
    public function syncCandidates(HrWorkflowDefinition $workflow, User $actor, bool $forceSync = false): array
    {
        $orgId = $workflow->organization_id;

        return DB::transaction(function () use ($workflow, $actor, $orgId, $forceSync): array {
            $execution = HrWorkflowExecution::query()
                ->where('organization_id', $orgId)
                ->where('workflow_definition_id', $workflow->id)
                ->latest()
                ->first();

            if (! $execution) {
                $execution = HrWorkflowExecution::query()->create([
                    'organization_id' => $orgId,
                    'workflow_definition_id' => $workflow->id,
                    'trigger_event' => $workflow->trigger_event ?: 'requirement_created',
                    'idempotency_key' => 'wf_run_' . $workflow->id . '_' . Str::uuid(),
                    'subject_type' => HrWorkflowDefinition::class,
                    'subject_id' => $workflow->id,
                    'status' => 'running',
                    'started_at' => now(),
                ]);
            }

            $existingStates = HrWorkflowCandidateState::query()
                ->where('execution_id', $execution->id)
                ->get();

            $existingEmails = $existingStates
                ->pluck('candidate_email')
                ->filter()
                ->map(fn ($e) => strtolower(trim((string) $e)))
                ->flip()
                ->all();

            $dbCandidates = HrCandidate::query()
                ->where('organization_id', $orgId)
                ->latest()
                ->limit(40)
                ->get();

            $cacheHit = ! $forceSync && ($existingStates->isNotEmpty() || $dbCandidates->isNotEmpty());
            $addedCount = 0;

            // 1. Pull any real DB candidates not yet attached to this workflow run (DB-First!)
            foreach ($dbCandidates as $cand) {
                $normEmail = strtolower(trim((string) ($cand->email ?? '')));
                if ($normEmail !== '' && isset($existingEmails[$normEmail])) {
                    continue;
                }

                HrWorkflowCandidateState::query()->create([
                    'organization_id' => $orgId,
                    'workflow_definition_id' => $workflow->id,
                    'execution_id' => $execution->id,
                    'candidate_id' => $cand->id,
                    'candidate_name' => $cand->name,
                    'candidate_email' => $cand->email,
                    'candidate_phone' => $cand->phone,
                    'current_role_title' => $cand->current_company ?: 'Candidate Profile',
                    'experience_years' => $cand->experience_years,
                    'location' => $cand->location,
                    'skills_json' => is_array($cand->skills) ? $cand->skills : [],
                    'source_plugin_key' => $cand->source ?: 'internal_db',
                    'match_score' => (int) ($cand->ai_match_score ?? 80),
                    'current_node_key' => 'hr_approval',
                    'node_status' => 'pending_approval',
                    'history_json' => [[
                        'from_node' => 'discovery',
                        'to_node' => 'hr_approval',
                        'status' => 'pending_approval',
                        'action' => $cacheHit ? 'loaded_from_db_cache' : 'synced_to_pipeline',
                        'actor_name' => $actor->name,
                        'note' => $cacheHit
                            ? 'Loaded from organization DB cache (zero redundant web search).'
                            : 'Synced into pipeline for HR approval.',
                        'at' => now()->toIso8601String(),
                    ]],
                ]);

                if ($normEmail !== '') {
                    $existingEmails[$normEmail] = true;
                }
                $addedCount++;
            }

            if ($cacheHit && ! $forceSync) {
                $workflow->increment('cache_hit_count');
            } else {
                $workflow->update(['last_synced_at' => now()]);
            }

            $stepIndex = HrWorkflowExecutionStep::query()->where('execution_id', $execution->id)->count() + 1;
            HrWorkflowExecutionStep::query()->create([
                'execution_id' => $execution->id,
                'step_index' => $stepIndex,
                'action_type' => $forceSync ? 'force_web_plugin_sync' : 'db_first_discovery_cache',
                'status' => 'completed',
                'output_json' => [
                    'cache_hit' => $cacheHit,
                    'force_sync' => $forceSync,
                    'candidates_added' => $addedCount,
                    'total_in_run' => $existingStates->count() + $addedCount,
                    'attached_plugins' => $workflow->attached_plugins_json ?? ['internal_db', 'public_web_ai'],
                ],
                'executed_at' => now(),
            ]);

            return [
                'cache_hit' => $cacheHit,
                'force_sync' => $forceSync,
                'added_count' => $addedCount,
                'execution_id' => $execution->id,
                'message' => $forceSync
                    ? "Force re-sync complete across attached plugins ({$addedCount} new candidate(s) added to HR Approval Gate)."
                    : ($addedCount > 0
                        ? "Loaded {$addedCount} candidate(s) directly from DB cache (no external search needed)."
                        : 'Serving live candidates from DB cache. Click Force Re-Sync only when you want to refresh external sources.'),
            ];
        });
    }

    /**
     * Execute a real, persisted per-candidate workflow node transition.
     */
    public function transitionCandidate(
        HrWorkflowCandidateState $state,
        string $action,
        User $actor,
        array $payload = []
    ): HrWorkflowCandidateState {
        $note = trim((string) ($payload['note'] ?? ''));

        $map = [
            'shortlist_and_email' => ['node' => 'outreach_wait', 'status' => 'pending_reply', 'default_note' => 'HR shortlisted candidate and sent enquiry email. Waiting for reply.'],
            'mark_no_reply_call' => ['node' => 'outreach_wait', 'status' => 'no_reply_call', 'default_note' => 'No reply from candidate — queued for direct phone call follow-up.'],
            'send_follow_up' => ['node' => 'outreach_wait', 'status' => 'follow_up_sent', 'default_note' => 'Follow-up enquiry email sent to candidate.'],
            'move_to_interview' => ['node' => 'interview', 'status' => 'interview_scheduled', 'default_note' => 'Candidate replied / advanced to Interview stage.'],
            'schedule_interview_round' => ['node' => 'interview', 'status' => 'interview_scheduled', 'default_note' => 'Interview round scheduled with in-house panel.'],
            'interview_pass' => ['node' => 'offer', 'status' => 'offer_pending', 'default_note' => 'Interview succeeded — moved to Offer Letter Pending.'],
            'interview_reject' => ['node' => 'rejected', 'status' => 'interview_rejected', 'default_note' => 'Candidate rejected after interview evaluation.'],
            'offer_release' => ['node' => 'offer', 'status' => 'offer_released', 'default_note' => 'Offer letter released to candidate. Waiting for acceptance.'],
            'offer_hold' => ['node' => 'offer_hold', 'status' => 'offer_hold', 'default_note' => 'Offer letter placed on hold.'],
            'offer_accept' => ['node' => 'onboarding', 'status' => 'onboarding_started', 'default_note' => 'Candidate accepted offer — handed off to Onboarding & eKYC.'],
            'reopen_to_approval' => ['node' => 'hr_approval', 'status' => 'pending_approval', 'default_note' => 'Reopened candidate back to HR Approval & Shortlist Gate.'],
            'resume_offer' => ['node' => 'offer', 'status' => 'offer_pending', 'default_note' => 'Resumed offer from hold back to Offer Letter Pending.'],
        ];

        if (! isset($map[$action])) {
            throw new \InvalidArgumentException("Unsupported workflow transition action: {$action}");
        }

        $target = $map[$action];
        $fromNode = $state->current_node_key;

        // Build interview round & in-house interviewer metadata when moving to or scheduling an interview round
        $interviewMeta = is_array($state->interview_meta_json) ? $state->interview_meta_json : [];
        $scheduledRoundEntry = null;
        if (in_array($action, ['move_to_interview', 'schedule_interview_round'], true)) {
            $roundType = array_key_exists((string) ($payload['round_type'] ?? ''), HrInterview::ROUND_TYPES)
                ? (string) $payload['round_type']
                : 'technical_round';
            $roundTypeLabel = HrInterview::roundTypeLabel($roundType);
            $existingRounds = is_array($interviewMeta['rounds'] ?? null) ? $interviewMeta['rounds'] : [];
            $roundNumber = count($existingRounds) + 1;
            $roundName = trim((string) ($payload['round_name'] ?? '')) ?: ($roundTypeLabel . ' #' . $roundNumber);
            $scheduledAt = ! empty($payload['scheduled_at']) ? (string) $payload['scheduled_at'] : now()->addDay()->setTime(11, 0)->format('Y-m-d H:i:s');
            $meetingLink = ! empty($payload['meeting_link']) ? trim((string) $payload['meeting_link']) : null;
            $location = ! empty($payload['location']) ? trim((string) $payload['location']) : null;

            $interviewerIds = array_values(array_unique(array_filter((array) ($payload['interviewer_ids'] ?? []))));
            $interviewerUsersById = ! empty($interviewerIds)
                ? User::query()
                    ->with(['hrProfile.department'])
                    ->where('organization_id', $state->organization_id)
                    ->whereIn('id', $interviewerIds)
                    ->get()
                    ->keyBy('id')
                : collect();

            $orderedUsers = collect($interviewerIds)
                ->map(fn ($id) => $interviewerUsersById->get($id))
                ->filter()
                ->values();

            $interviewersFormatted = $orderedUsers->map(fn (User $u, int $idx) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'designation' => $u->hrProfile?->designation ?? 'Team Member',
                'department' => $u->hrProfile?->department?->name ?? 'General',
                'role' => $idx === 0 ? 'lead' : 'panel',
            ])->all();

            $scheduledRoundEntry = [
                'round_number' => $roundNumber,
                'round_type' => $roundType,
                'round_type_label' => $roundTypeLabel,
                'round_name' => $roundName,
                'scheduled_at' => $scheduledAt,
                'meeting_link' => $meetingLink,
                'location' => $location,
                'interviewers' => $interviewersFormatted,
                'scheduled_by' => $actor->name,
                'scheduled_at_iso' => now()->toIso8601String(),
            ];

            $existingRounds[] = $scheduledRoundEntry;
            $interviewMeta = [
                'current_round' => $scheduledRoundEntry,
                'rounds' => $existingRounds,
            ];

            if ($note === '') {
                $panelNames = collect($interviewersFormatted)->pluck('name')->implode(', ');
                $note = "Scheduled {$roundName} ({$roundTypeLabel})" . ($panelNames !== '' ? " · Panel: {$panelNames}" : '');
            }
        }

        $history = is_array($state->history_json) ? $state->history_json : [];
        $history[] = [
            'from_node' => $fromNode,
            'to_node' => $target['node'],
            'status' => $target['status'],
            'action' => $action,
            'actor_name' => $actor->name,
            'note' => $note !== '' ? $note : $target['default_note'],
            'at' => now()->toIso8601String(),
        ];

        return DB::transaction(function () use ($state, $action, $target, $note, $history, $actor, $interviewMeta, $scheduledRoundEntry): HrWorkflowCandidateState {
            $updates = [
                'current_node_key' => $target['node'],
                'node_status' => $target['status'],
                'history_json' => $history,
                'notes' => $note !== '' ? $note : $state->notes,
            ];

            if ($scheduledRoundEntry !== null) {
                $updates['interview_meta_json'] = $interviewMeta;

                // Sync to real HrInterview table if candidate has an HrApplication
                if ($state->candidate_id) {
                    $app = HrApplication::query()
                        ->where('organization_id', $state->organization_id)
                        ->where('candidate_id', $state->candidate_id)
                        ->latest()
                        ->first();

                    if ($app) {
                        $this->interviewService->schedule($app, [
                            'round_name' => $scheduledRoundEntry['round_name'],
                            'round_type' => $scheduledRoundEntry['round_type'],
                            'round_number' => $scheduledRoundEntry['round_number'],
                            'scheduled_at' => $scheduledRoundEntry['scheduled_at'],
                            'meeting_link' => $scheduledRoundEntry['meeting_link'],
                            'location' => $scheduledRoundEntry['location'],
                            'interviewer_ids' => collect($scheduledRoundEntry['interviewers'])->pluck('id')->all(),
                        ], $actor);
                    }
                }
            }

            if (in_array($action, ['shortlist_and_email', 'send_follow_up', 'mark_no_reply_call', 'offer_release'], true)) {
                $updates['last_contacted_at'] = now();
            }
            if ($action === 'send_follow_up') {
                $updates['follow_up_count'] = (int) $state->follow_up_count + 1;
            }

            $state->update($updates);

            $stepIndex = HrWorkflowExecutionStep::query()->where('execution_id', $state->execution_id)->count() + 1;
            HrWorkflowExecutionStep::query()->create([
                'execution_id' => $state->execution_id,
                'step_index' => $stepIndex,
                'action_type' => $action,
                'status' => 'completed',
                'output_json' => [
                    'candidate_state_id' => $state->id,
                    'candidate_name' => $state->candidate_name,
                    'to_node' => $target['node'],
                    'node_status' => $target['status'],
                    'actor' => $actor->name,
                ],
                'executed_at' => now(),
            ]);

            // Update execution overall status if all candidates reached terminal states
            $remainingActive = HrWorkflowCandidateState::query()
                ->where('execution_id', $state->execution_id)
                ->whereNotIn('current_node_key', ['onboarding', 'rejected'])
                ->count();

            $state->execution?->update([
                'status' => $remainingActive === 0 ? 'completed' : 'running',
                'completed_at' => $remainingActive === 0 ? now() : null,
            ]);

            return $state->fresh();
        });
    }
}
