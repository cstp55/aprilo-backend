<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrAsset;
use App\Models\HrChecklist;
use App\Models\HrChecklistItem;
use App\Models\HrEmployeeVerification;
use App\Models\HrOnboardingAgreement;
use App\Services\Hr\OnboardingVerificationService;
use App\Services\Hr\RecruitmentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OnboardingPipelineController extends Controller
{
    public function __construct(
        private readonly OnboardingVerificationService $verificationService,
        private readonly RecruitmentAccessService $access
    ) {}

    /**
     * Server-side paginated Onboarding & eKYC Directory (built for 100,000+ employees).
     * Returns lightweight table rows; full gates/logs are fetched on-demand when HR selects one employee.
     */
    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $perPage = max(10, min(100, (int) $request->query('per_page', 20)));

        $query = HrChecklist::query()
            ->with(['user:id,name,email', 'user.hrProfile.department:id,name', 'items'])
            ->where('organization_id', $orgId);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search): void {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $paginated = $query->latest()->paginate($perPage);

        $rows = collect($paginated->items())->map(function (HrChecklist $c): array {
            $totalSteps = $c->items->count();
            $completedSteps = $c->items->where('is_completed', true)->count();
            $pct = $totalSteps > 0 ? (int) round(($completedSteps / $totalSteps) * 100) : 0;
            $firstPending = $c->items->firstWhere('is_completed', false);

            return [
                'id' => $c->id,
                'user_id' => $c->user_id,
                'employee_name' => $c->user?->name ?? 'Unknown Employee',
                'employee_email' => $c->user?->email ?? '',
                'department' => $c->user?->hrProfile?->department?->name ?? 'Unassigned',
                'title' => $c->title,
                'type' => $c->type,
                'status' => $c->status,
                'completed_steps' => $completedSteps,
                'total_steps' => $totalSteps,
                'completion_percent' => $pct,
                'next_step_title' => $firstPending?->title,
                'target_date' => $c->target_date?->toDateString(),
            ];
        })->all();

        // Fast SQL-aggregated KPIs
        $totalAll = HrChecklist::query()->where('organization_id', $orgId)->count();
        $completedAll = HrChecklist::query()->where('organization_id', $orgId)->where('status', 'completed')->count();
        $inProgressAll = max(0, $totalAll - $completedAll);
        $pendingKyc = HrEmployeeVerification::query()
            ->where('organization_id', $orgId)
            ->where('status', 'pending_review')
            ->count();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'analytics' => [
                'total' => $totalAll,
                'in_progress' => $inProgressAll,
                'completed' => $completedAll,
                'pending_kyc_reviews' => $pendingKyc,
            ],
        ]);
    }

    public function pipeline(Request $request, HrChecklist $checklist): JsonResponse
    {
        abort_unless($this->access->canAccessOrganization($request->user(), $checklist->organization_id), 403);

        // Ensure a final Welcome Kit Handover step exists on onboarding checklists so the journey ends with Welcome Kit
        if ($checklist->type === 'onboarding' && ! $checklist->items()->where('title', 'like', '%Welcome Kit%')->exists()) {
            $maxOrder = (int) ($checklist->items()->max('sort_order') ?? 0);
            HrChecklistItem::query()->create([
                'organization_id' => $checklist->organization_id,
                'checklist_id' => $checklist->id,
                'title' => 'Provide Employee Welcome Kit & Final Orientation',
                'assigned_role' => 'hr_admin',
                'verification_rule' => 'human_evidence_required',
                'status' => 'pending',
                'sort_order' => $maxOrder + 1,
                'is_completed' => false,
            ]);
        }

        $report = $this->verificationService->pipelineReport($checklist);
        $agreement = HrOnboardingAgreement::query()
            ->where('organization_id', $checklist->organization_id)
            ->where('checklist_id', $checklist->id)
            ->first();

        $report['agreement'] = $agreement
            ? app(OnboardingAgreementController::class)->formatAgreement($agreement)
            : null;

        $report['available_assets'] = HrAsset::query()
            ->where('organization_id', $checklist->organization_id)
            ->where('status', 'in_stock')
            ->orderBy('asset_code')
            ->limit(50)
            ->get(['id', 'asset_code', 'name', 'category', 'serial_number']);

        $report['assigned_assets'] = HrAsset::query()
            ->where('organization_id', $checklist->organization_id)
            ->where('assigned_to_user_id', $checklist->user_id)
            ->get(['id', 'asset_code', 'name', 'category', 'status']);

        return response()->json([
            'data' => $report,
        ]);
    }

    public function submitKyc(Request $request, HrChecklist $checklist): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->access->canAccessOrganization($actor, $checklist->organization_id), 403);

        $validated = $request->validate([
            'verification_type' => ['required', Rule::in(array_keys(HrEmployeeVerification::TYPES))],
            'document_number' => ['nullable', 'string', 'max:64'],
            'document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $verification = $this->verificationService->submitVerification(
            $checklist->organization,
            $checklist->user,
            $validated['verification_type'],
            $validated['document_number'] ?? null,
            $request->file('document_file'),
            $actor,
            $checklist
        );

        return response()->json(['data' => $verification], 201);
    }

    public function reviewVerification(Request $request, HrEmployeeVerification $verification): JsonResponse
    {
        $reviewer = $request->user();
        abort_unless($this->access->canAccessOrganization($reviewer, $verification->organization_id), 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'rejected'])],
            'feedback_notes' => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->verificationService->reviewVerification(
            $verification,
            $validated['decision'],
            $reviewer,
            $validated['feedback_notes'] ?? null,
            $validated['rejection_reason'] ?? null
        );

        return response()->json(['data' => $updated]);
    }

    public function verifyStep(Request $request, HrChecklistItem $item): JsonResponse
    {
        $actor = $request->user();
        $checklist = $item->checklist;
        abort_unless($this->access->canAccessOrganization($actor, $checklist->organization_id), 403);

        $validated = $request->validate([
            'evidence_notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $updatedChecklist = $this->verificationService->verifyAndCompleteItem(
            $item,
            $actor,
            $validated['evidence_notes'] ?? null
        );

        return response()->json([
            'data' => $this->verificationService->pipelineReport($updatedChecklist),
        ]);
    }
}
