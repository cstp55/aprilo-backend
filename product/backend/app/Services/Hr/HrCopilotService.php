<?php

namespace App\Services\Hr;

use App\Models\HrAsset;
use App\Models\HrChecklist;
use App\Models\HrEmployeeLiability;
use App\Models\HrEmployeeProfile;
use App\Models\HrEmployeeVerification;
use App\Models\HrHiringRequirement;
use App\Models\HrMailMessage;
use App\Models\HrPurchaseOrder;
use App\Models\HrSourcingResult;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\User;
use App\Models\WfhRequest;

/**
 * Live Database-Backed AI HR Co-Pilot.
 *
 * Queries real tenant database records (HR Mail, Requirements, Candidates,
 * Onboarding/eKYC, Leaves, Assets, Procurement, Liabilities) and executes
 * safe HR actions (such as creating a new Hiring Requirement on command).
 * Never returns fabricated metrics.
 */
class HrCopilotService
{
    public function __construct(
        private readonly HrMailService $mailService,
        private readonly RequirementWorkflowService $requirementWorkflow
    ) {}

    /**
     * @return array{answer: string, intent: string, data_snapshot: array<string, mixed>, action_taken: ?array<string, mixed>}
     */
    public function handlePrompt(Organization $org, User $actor, string $prompt): array
    {
        $clean = trim($prompt);
        $lower = mb_strtolower($clean);

        // 1. ACTION INTENT: Create a new Hiring Requirement directly via Co-Pilot
        if (preg_match('/\b(create|open|start|post)\b.*\b(requirement|hiring|job|role|developers?|engineers?)\b/i', $lower)
            && (str_contains($lower, 'need') || str_contains($lower, 'hire') || str_contains($lower, 'developer') || str_contains($lower, 'engineer'))) {
            $req = $this->requirementWorkflow->createRequirement($org, $actor, [
                'raw_prompt' => $clean,
            ]);

            return [
                'intent' => 'create_requirement',
                'answer' => sprintf(
                    "Created Hiring Requirement %s: \"%s\" (%d opening(s), location: %s, status: %s). Extracted %d skill criteria. Open Hiring Requirements to approve and run sourcing.",
                    $req->requirement_code,
                    $req->title,
                    $req->headcount,
                    $req->location ?: 'Unspecified',
                    str_replace('_', ' ', $req->status),
                    $req->skills->count()
                ),
                'data_snapshot' => [
                    'requirement_id' => $req->id,
                    'requirement_code' => $req->requirement_code,
                ],
                'action_taken' => [
                    'type' => 'requirement_created',
                    'code' => $req->requirement_code,
                    'url' => '/admin/hr/requirements',
                ],
            ];
        }

        // 2. TODAY'S HR MAIL DIGEST
        if (str_contains($lower, 'mail') || str_contains($lower, 'email') || str_contains($lower, 'inbox')) {
            $summary = $this->mailService->getTodaySummary($org);
            $lines = [
                "Today's HR Mail Summary ({$org->name}):",
                "- Total emails received today: {$summary['today_total']} (All-time: {$summary['all_time_total']}, Unread: {$summary['unread_count']}, Urgent today: {$summary['urgent_today']})",
            ];
            foreach ($summary['breakdown'] as $row) {
                if ($row['today_count'] > 0 || $row['total_count'] > 0) {
                    $lines[] = "  • {$row['label']}: {$row['today_count']} today ({$row['total_count']} total)";
                }
            }
            if ($summary['all_time_total'] === 0) {
                $lines[] = "No emails synced yet. Connect & approve your organization HR mailbox under HR Mail Inbox.";
            }

            return [
                'intent' => 'mail_summary',
                'answer' => implode("\n", $lines),
                'data_snapshot' => $summary,
                'action_taken' => null,
            ];
        }

        // 3. TOP CANDIDATES / RECRUITMENT PIPELINE
        if (str_contains($lower, 'candidate') || str_contains($lower, 'java') || str_contains($lower, 'match') || str_contains($lower, 'shortlist')) {
            $top = HrSourcingResult::query()
                ->with('requirement:id,requirement_code,title')
                ->where('organization_id', $org->id)
                ->where('is_duplicate', false)
                ->orderByDesc('match_score')
                ->limit(5)
                ->get();

            if ($top->isEmpty()) {
                return [
                    'intent' => 'top_candidates',
                    'answer' => 'No sourced candidates found in the database yet. Approve a Hiring Requirement and execute a sourcing run to populate ranked matches.',
                    'data_snapshot' => ['count' => 0],
                    'action_taken' => null,
                ];
            }

            $lines = ['Top Ranked Candidates in Database:'];
            foreach ($top as $idx => $c) {
                $lines[] = sprintf(
                    '%d. %s — %d%% match (%s, %s yrs, status: %s) for %s',
                    $idx + 1,
                    $c->candidate_name,
                    $c->match_score,
                    $c->location ?: 'Location unspecified',
                    $c->experience_years ?? 'N/A',
                    $c->hr_selection_status,
                    $c->requirement?->requirement_code ?? 'Req'
                );
            }

            return [
                'intent' => 'top_candidates',
                'answer' => implode("\n", $lines),
                'data_snapshot' => ['count' => $top->count()],
                'action_taken' => null,
            ];
        }

        // 4. ONBOARDING & eKYC BLOCKERS
        if (str_contains($lower, 'onboard') || str_contains($lower, 'kyc') || str_contains($lower, 'aadhaar') || str_contains($lower, 'pan') || str_contains($lower, 'block')) {
            $inProgress = HrChecklist::query()->where('organization_id', $org->id)->where('status', '!=', 'completed')->count();
            $pendingKyc = HrEmployeeVerification::query()->where('organization_id', $org->id)->where('status', 'pending_review')->count();

            return [
                'intent' => 'onboarding_status',
                'answer' => "Onboarding & eKYC Live Status:\n- Active onboarding pipelines: {$inProgress}\n- Pending PAN/Aadhaar eKYC human reviews: {$pendingKyc}\nOpen Onboarding & eKYC in the left sidebar to inspect individual employee verification gates.",
                'data_snapshot' => ['in_progress' => $inProgress, 'pending_kyc' => $pendingKyc],
                'action_taken' => null,
            ];
        }

        // 5. ASSETS, PROCUREMENT & LIABILITIES
        if (str_contains($lower, 'asset') || str_contains($lower, 'laptop') || str_contains($lower, 'procurement') || str_contains($lower, 'po') || str_contains($lower, 'liabilit') || str_contains($lower, 'advance')) {
            $totalAssets = HrAsset::query()->where('organization_id', $org->id)->count();
            $inStock = HrAsset::query()->where('organization_id', $org->id)->where('status', 'in_stock')->count();
            $assigned = HrAsset::query()->where('organization_id', $org->id)->where('status', 'assigned')->count();
            $bookVal = (int) HrAsset::query()->where('organization_id', $org->id)->sum('current_book_value');
            $openPos = HrPurchaseOrder::query()->where('organization_id', $org->id)->whereNotIn('status', ['completed', 'rejected'])->count();
            $recoverables = (int) HrEmployeeLiability::query()->where('organization_id', $org->id)->whereIn('status', ['active', 'partially_recovered'])->sum('outstanding_amount');

            return [
                'intent' => 'workplace_assets',
                'answer' => sprintf(
                    "Workplace Assets & Financial Exposure:\n- Registered Assets: %d (%d assigned, %d in stock)\n- Asset Net Book Value: ₹%s\n- Open Purchase Orders: %d\n- Outstanding Employee Recoverables: ₹%s",
                    $totalAssets,
                    $assigned,
                    $inStock,
                    number_format($bookVal),
                    $openPos,
                    number_format($recoverables)
                ),
                'data_snapshot' => compact('totalAssets', 'inStock', 'assigned', 'bookVal', 'openPos', 'recoverables'),
                'action_taken' => null,
            ];
        }

        // 6. DEFAULT: COMPLETE LIVE EXECUTIVE BRIEFING
        $empCount = HrEmployeeProfile::query()->where('organization_id', $org->id)->count();
        $reqCount = HrHiringRequirement::query()->where('organization_id', $org->id)->count();
        $awaitingApproval = HrHiringRequirement::query()->where('organization_id', $org->id)->whereNull('approved_at')->count();
        $pendingLeaves = LeaveRequest::query()->where('organization_id', $org->id)->where('status', 'pending')->count();
        $pendingWfh = WfhRequest::query()->where('organization_id', $org->id)->where('status', 'pending')->count();
        $mailToday = HrMailMessage::query()->where('organization_id', $org->id)->where('received_at', '>=', now()->startOfDay())->count();

        return [
            'intent' => 'executive_briefing',
            'answer' => implode("\n", [
                "Live Executive Briefing for {$org->name}:",
                "- Workforce: {$empCount} employee profile(s)",
                "- Hiring Requirements: {$reqCount} total ({$awaitingApproval} awaiting HR approval)",
                "- Pending Approvals: {$pendingLeaves} leave request(s), {$pendingWfh} WFH request(s)",
                "- Today's HR Mails: {$mailToday} email(s) received & categorized",
                "Try asking: \"Today's HR mail summary\", \"Top Java candidates\", \"Asset & PO status\", or \"Create requirement: I need 3 Java developers in Hyderabad\".",
            ]),
            'data_snapshot' => compact('empCount', 'reqCount', 'awaitingApproval', 'pendingLeaves', 'pendingWfh', 'mailToday'),
            'action_taken' => null,
        ];
    }
}
