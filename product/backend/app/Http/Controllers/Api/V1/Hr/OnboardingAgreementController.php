<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrChecklist;
use App\Models\HrChecklistItem;
use App\Models\HrOnboardingAgreement;
use App\Models\HrOnboardingPipelineLog;
use App\Models\HrOrganizationSetting;
use App\Services\Hr\RecruitmentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OnboardingAgreementController extends Controller
{
    public function __construct(
        private readonly RecruitmentAccessService $access
    ) {}

    /**
     * Generate or retrieve a tokenized Digital Signature Link for an onboarding employee's agreement.
     */
    public function generateLink(Request $request, HrChecklist $checklist): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->access->canAccessOrganization($actor, $checklist->organization_id), 403);

        $org = $checklist->organization;
        $employee = $checklist->user;
        $brand = HrOrganizationSetting::query()->where('organization_id', $org->id)->first();
        $companyName = $brand?->company_display_name ?: $org->name;

        $agreementItem = $checklist->items()
            ->where(function ($q): void {
                $q->where('title', 'like', '%Agreement%')
                    ->orWhere('title', 'like', '%Offer%')
                    ->orWhere('title', 'like', '%Appointment%');
            })
            ->first();

        $agreement = HrOnboardingAgreement::query()->firstOrCreate(
            [
                'organization_id' => $org->id,
                'checklist_id' => $checklist->id,
            ],
            [
                'checklist_item_id' => $agreementItem?->id,
                'user_id' => $employee->id,
                'agreement_title' => 'Employment & Confidentiality Agreement',
                'agreement_body' => $this->defaultAgreementText($companyName, $employee->name, $employee->email),
                'sign_token' => 'sign_' . Str::random(42),
                'status' => 'sent',
                'created_by' => $actor->id,
            ]
        );

        HrOnboardingPipelineLog::query()->create([
            'organization_id' => $org->id,
            'user_id' => $employee->id,
            'checklist_id' => $checklist->id,
            'checklist_item_id' => $agreement->checklist_item_id,
            'actor_user_id' => $actor->id,
            'event_type' => 'agreement_link_generated',
            'status' => 'passed',
            'reason' => "Digital signature link generated for {$employee->name} ({$agreement->agreement_title}).",
            'occurred_at' => now(),
        ]);

        return response()->json([
            'data' => $this->formatAgreement($agreement),
            'message' => 'Digital signature link is ready. Share this link with the employee to sign and archive the agreement.',
        ]);
    }

    /**
     * Public Tokenized Digital Signature & Signed Agreement Certificate Page.
     */
    public function showPublicSignPage(string $token): View
    {
        $agreement = HrOnboardingAgreement::query()
            ->with(['organization', 'employee'])
            ->where('sign_token', $token)
            ->firstOrFail();

        $brand = HrOrganizationSetting::query()
            ->where('organization_id', $agreement->organization_id)
            ->first();

        return view('hr.sign-agreement', [
            'agreement' => $agreement,
            'brand' => $brand,
        ]);
    }

    /**
     * Public Digital Signature Submission (supports both HTML form POST and JSON API).
     */
    public function submitPublicSignature(Request $request, string $token): JsonResponse|RedirectResponse
    {
        $agreement = HrOnboardingAgreement::query()
            ->with(['checklist', 'employee'])
            ->where('sign_token', $token)
            ->firstOrFail();

        if ($agreement->status === 'signed') {
            if ($request->expectsJson()) {
                return response()->json(['data' => $this->formatAgreement($agreement), 'message' => 'Agreement is already digitally signed.']);
            }

            return redirect()->route('hr.public.sign-agreement', ['token' => $token]);
        }

        $validated = $request->validate([
            'signed_by_name' => ['required', 'string', 'min:3', 'max:160'],
            'consent_accepted' => ['accepted'],
        ]);

        $signedAt = now();
        $signedName = trim($validated['signed_by_name']);
        $hashPayload = implode('|', [
            $agreement->id,
            $agreement->organization_id,
            $agreement->user_id,
            $signedName,
            $signedAt->toIso8601String(),
            $agreement->agreement_body,
        ]);

        $agreement->update([
            'status' => 'signed',
            'signed_by_name' => $signedName,
            'signed_email' => $agreement->employee?->email,
            'signed_ip' => $request->ip(),
            'signed_user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
            'signed_at' => $signedAt,
            'document_hash' => hash('sha256', $hashPayload),
        ]);

        // Automatically mark the linked Agreement checklist step as completed
        if ($agreement->checklist_item_id) {
            HrChecklistItem::query()
                ->where('id', $agreement->checklist_item_id)
                ->update([
                    'is_completed' => true,
                    'completed_at' => $signedAt,
                    'status' => 'verified',
                    'evidence_notes' => "Digitally signed by {$signedName} (SHA-256: " . substr($agreement->document_hash, 0, 16) . '...)',
                ]);
        }

        HrOnboardingPipelineLog::query()->create([
            'organization_id' => $agreement->organization_id,
            'user_id' => $agreement->user_id,
            'checklist_id' => $agreement->checklist_id,
            'checklist_item_id' => $agreement->checklist_item_id,
            'actor_user_id' => $agreement->user_id,
            'event_type' => 'agreement_signed',
            'status' => 'passed',
            'reason' => "Employment agreement digitally signed by {$signedName} from IP {$request->ip()}. Document archived permanently.",
            'occurred_at' => $signedAt,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->formatAgreement($agreement->fresh()),
                'message' => 'Agreement digitally signed and archived permanently.',
            ]);
        }

        return redirect()->route('hr.public.sign-agreement', ['token' => $token])
            ->with('signed_success', 'Thank you! Your Employment Agreement has been digitally signed and archived.');
    }

    /**
     * @return array<string, mixed>
     */
    public function formatAgreement(HrOnboardingAgreement $agreement): array
    {
        return [
            'id' => $agreement->id,
            'agreement_title' => $agreement->agreement_title,
            'status' => $agreement->status,
            'sign_token' => $agreement->sign_token,
            'sign_url' => url('/onboarding/sign/' . $agreement->sign_token),
            'signed_by_name' => $agreement->signed_by_name,
            'signed_email' => $agreement->signed_email,
            'signed_ip' => $agreement->signed_ip,
            'signed_at' => $agreement->signed_at?->toIso8601String(),
            'document_hash' => $agreement->document_hash,
        ];
    }

    private function defaultAgreementText(string $companyName, string $employeeName, string $employeeEmail): string
    {
        return <<<TEXT
EMPLOYMENT, CONFIDENTIALITY & WORKPLACE POLICY AGREEMENT

Company: {$companyName}
Employee: {$employeeName} ({$employeeEmail})

1. Employment & Role Obligations
The Employee agrees to perform their assigned duties faithfully in accordance with {$companyName} workplace policies, code of conduct, and security guidelines.

2. Confidentiality & Intellectual Property
All source code, client data, business strategies, and operational records accessed during employment remain the exclusive property of {$companyName} and shall not be disclosed to unauthorized parties.

3. Company Assets & Handover
All IT equipment, access cards, and workplace assets allocated during onboarding remain company property and must be returned in good condition upon transfer or separation.

4. Digital Signature Verification
By signing below, the Employee confirms acceptance of these terms. A tamper-evident SHA-256 certificate, IP address, and timestamp are permanently archived in Aprilo HR.
TEXT;
    }
}
