<?php

namespace App\Services\Hr;

use App\Models\HrChecklist;
use App\Models\HrChecklistItem;
use App\Models\HrEmployeeVerification;
use App\Models\HrIssuedDocument;
use App\Models\HrOnboardingPipelineLog;
use App\Models\IdCard;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class OnboardingVerificationService
{
    /**
     * Validate and store an employee eKYC / compliance record (PAN, Aadhaar, Education, Bank, BGV).
     * Never stores raw 12-digit Aadhaar or full PAN in plaintext — stores masked value + SHA-256 hash.
     */
    public function submitVerification(
        Organization $organization,
        User $employee,
        string $type,
        ?string $documentNumber,
        ?UploadedFile $file,
        User $actor,
        ?HrChecklist $checklist = null
    ): HrEmployeeVerification {
        $normalized = $documentNumber ? strtoupper(preg_replace('/[\s-]+/', '', trim($documentNumber))) : null;
        [$formatValid, $formatError, $masked] = $this->validateDocumentFormat($type, $normalized);

        if (! $formatValid) {
            if ($checklist) {
                $this->logEvent($organization->id, $checklist->id, null, $employee->id, 'kyc_rejected', 'failed', $formatError, $actor->id, [
                    'verification_type' => $type,
                ]);
            }

            throw ValidationException::withMessages([
                'document_number' => [$formatError],
            ]);
        }

        $storagePath = null;
        if ($file) {
            $storagePath = $file->store("private/hr/kyc/{$organization->id}/{$employee->id}", 'local');
        }

        $verification = HrEmployeeVerification::updateOrCreate(
            [
                'organization_id' => $organization->id,
                'user_id' => $employee->id,
                'verification_type' => $type,
            ],
            [
                'document_number_masked' => $masked,
                'document_number_hash' => $normalized ? hash('sha256', $normalized) : null,
                'storage_disk' => 'local',
                'storage_path' => $storagePath,
                'provider' => 'manual_hr', // Ready for future uidai_ekyc / nsdl_pan provider adapter
                'format_valid' => true,
                'status' => 'pending_review',
                'verified_by' => null,
                'verified_at' => null,
                'rejection_reason' => null,
            ]
        );

        if ($checklist) {
            $this->logEvent(
                $organization->id,
                $checklist->id,
                null,
                $employee->id,
                'document_uploaded',
                'info',
                "Submitted {$type} ({$masked}) for human HR verification.",
                $actor->id,
                ['verification_id' => $verification->id, 'provider' => $verification->provider]
            );
        }

        return $verification;
    }

    /**
     * Human HR verification (or future UIDAI/NSDL webhook callback) approves or rejects eKYC with feedback.
     */
    public function reviewVerification(
        HrEmployeeVerification $verification,
        string $decision,
        User $reviewer,
        ?string $feedbackNotes = null,
        ?string $rejectionReason = null
    ): HrEmployeeVerification {
        $isApproved = $decision === 'verified';

        $verification->update([
            'status' => $isApproved ? 'verified' : 'rejected',
            'verified_by' => $reviewer->id,
            'verified_at' => $isApproved ? now() : null,
            'feedback_notes' => $feedbackNotes,
            'rejection_reason' => $isApproved ? null : ($rejectionReason ?: 'Document rejected by HR reviewer.'),
        ]);

        // Log against any active onboarding checklist for this employee
        $checklist = HrChecklist::query()
            ->where('organization_id', $verification->organization_id)
            ->where('user_id', $verification->user_id)
            ->where('type', 'onboarding')
            ->latest()
            ->first();

        if ($checklist) {
            $this->logEvent(
                $verification->organization_id,
                $checklist->id,
                null,
                $verification->user_id,
                $isApproved ? 'kyc_verified' : 'kyc_rejected',
                $isApproved ? 'passed' : 'blocked',
                $isApproved
                    ? "{$verification->verification_type} verified by {$reviewer->name}." . ($feedbackNotes ? " Feedback: {$feedbackNotes}" : '')
                    : "{$verification->verification_type} rejected: {$verification->rejection_reason}",
                $reviewer->id,
                ['verification_id' => $verification->id, 'verification_type' => $verification->verification_type]
            );
        }

        return $verification->fresh(['verifier:id,name,email']);
    }

    /**
     * Enforced real verification gate for a checklist item — NEVER assumes an item is done from a bare checkbox!
     * Throws ValidationException (422) and logs a `gate_blocked` event if the underlying proof is missing.
     */
    public function verifyAndCompleteItem(
        HrChecklistItem $item,
        User $actor,
        ?string $evidenceNotes = null
    ): HrChecklist {
        $checklist = $item->checklist()->with(['user', 'items'])->firstOrFail();
        $employee = $checklist->user;
        $orgId = $checklist->organization_id;

        [$passed, $blockerReason] = $this->evaluateGate($item, $orgId, $employee->id, $evidenceNotes);

        if (! $passed) {
            $item->update([
                'is_completed' => false,
                'status' => 'blocked',
                'blocked_reason' => $blockerReason,
            ]);

            $this->logEvent(
                $orgId,
                $checklist->id,
                $item->id,
                $employee->id,
                'gate_blocked',
                'blocked',
                $blockerReason,
                $actor->id,
                ['verification_rule' => $item->verification_rule]
            );

            throw ValidationException::withMessages([
                'verification_gate' => [$blockerReason],
            ]);
        }

        $item->update([
            'is_completed' => true,
            'status' => 'verified',
            'blocked_reason' => null,
            'evidence_notes' => $evidenceNotes ?: $item->evidence_notes,
            'completed_by' => $actor->id,
            'verified_by' => $actor->id,
            'completed_at' => now(),
        ]);

        $this->logEvent(
            $orgId,
            $checklist->id,
            $item->id,
            $employee->id,
            'step_verified',
            'passed',
            "Step '{$item->title}' passed verification gate ({$item->verification_rule}).",
            $actor->id,
            ['evidence_notes' => $evidenceNotes]
        );

        $checklist->refresh()->load('items');
        $allVerified = $checklist->items->isNotEmpty() && $checklist->items->every(fn (HrChecklistItem $i) => $i->is_completed);

        if ($allVerified) {
            $checklist->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $this->logEvent(
                $orgId,
                $checklist->id,
                null,
                $employee->id,
                'pipeline_completed',
                'passed',
                "All {$checklist->items->count()} verified onboarding steps completed.",
                $actor->id
            );
        }

        return $checklist->load(['user.hrProfile.department', 'items']);
    }

    /**
     * Full pipeline audit view: shows exact progress, where onboarding is stopped, why it is pending, and chronological logs.
     */
    public function pipelineReport(HrChecklist $checklist): array
    {
        $checklist->load(['user.hrProfile.department', 'items']);
        $employee = $checklist->user;
        $orgId = $checklist->organization_id;

        $itemsState = [];
        $blockers = [];

        foreach ($checklist->items as $item) {
            $gate = $item->is_completed
                ? [true, null]
                : $this->evaluateGate($item, $orgId, $employee->id, $item->evidence_notes);

            $row = [
                'id' => $item->id,
                'title' => $item->title,
                'owner_team' => $item->owner_team,
                'verification_rule' => $item->verification_rule,
                'is_completed' => (bool) $item->is_completed,
                'status' => $item->is_completed ? 'verified' : ($gate[0] ? 'ready_to_verify' : 'blocked'),
                'blocked_reason' => $item->is_completed ? null : $gate[1],
                'evidence_notes' => $item->evidence_notes,
            ];
            $itemsState[] = $row;

            if (! $item->is_completed && ! $gate[0]) {
                $blockers[] = [
                    'item_id' => $item->id,
                    'step' => $item->title,
                    'owner_team' => $item->owner_team,
                    'why_pending' => $gate[1],
                ];
            }
        }

        $verifications = HrEmployeeVerification::query()
            ->with('verifier:id,name,email')
            ->where('organization_id', $orgId)
            ->where('user_id', $employee->id)
            ->get();

        $logs = HrOnboardingPipelineLog::query()
            ->with('actor:id,name,email')
            ->where('checklist_id', $checklist->id)
            ->orderByDesc('occurred_at')
            ->limit(50)
            ->get();

        $completedCount = collect($itemsState)->where('is_completed', true)->count();
        $totalCount = count($itemsState);

        return [
            'checklist' => [
                'id' => $checklist->id,
                'type' => $checklist->type,
                'title' => $checklist->title,
                'status' => $checklist->status,
                'target_date' => $checklist->target_date?->format('Y-m-d'),
                'completion_percent' => $totalCount > 0 ? (int) round(($completedCount / $totalCount) * 100) : 0,
                'completed_steps' => $completedCount,
                'total_steps' => $totalCount,
                'current_stopped_at' => $blockers[0]['step'] ?? null,
                'current_blocker_reason' => $blockers[0]['why_pending'] ?? null,
            ],
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'employee_id' => $employee->employee_id,
                'department' => $employee->hrProfile?->department?->name,
            ],
            'blockers' => $blockers,
            'steps' => $itemsState,
            'verifications' => $verifications,
            'pipeline_logs' => $logs,
        ];
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function evaluateGate(HrChecklistItem $item, string $orgId, string $userId, ?string $evidenceNotes): array
    {
        $rule = $item->verification_rule ?: 'human_evidence_required';

        return match ($rule) {
            'kyc_pan_verified' => $this->checkKycVerified($orgId, $userId, 'pan', 'PAN card eKYC is not yet verified by HR (or NSDL). Upload PAN and complete human verification first.'),
            'kyc_aadhaar_verified' => $this->checkKycVerified($orgId, $userId, 'aadhaar', 'Aadhaar eKYC is not yet verified by HR (or UIDAI). Upload Aadhaar and complete verification first.'),
            'offer_letter_issued' => HrIssuedDocument::query()
                ->where('organization_id', $orgId)
                ->where('user_id', $userId)
                ->whereHas('template', fn ($q) => $q->where('category', 'offer'))
                ->exists()
                ? [true, null]
                : [false, 'No official Offer Letter has been issued for this employee yet. Issue the Offer Letter from Letters & Docs first.'],
            'id_card_active' => IdCard::query()
                ->where('organization_id', $orgId)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->exists()
                ? [true, null]
                : [false, 'No active Digital Employee ID Card exists for this employee. Issue an active ID Card first.'],
            'human_evidence_required' => strlen(trim((string) ($evidenceNotes ?: $item->evidence_notes))) >= 5
                ? [true, null]
                : [false, 'Verification evidence/feedback notes (min 5 chars, e.g. laptop serial, email created, or handover confirmation) are required before completing this step.'],
            default => [true, null],
        };
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function checkKycVerified(string $orgId, string $userId, string $type, string $defaultMsg): array
    {
        $record = HrEmployeeVerification::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $userId)
            ->where('verification_type', $type)
            ->first();

        if (! $record) {
            return [false, $defaultMsg];
        }

        if ($record->status === 'verified' && $record->format_valid) {
            return [true, null];
        }

        if ($record->status === 'rejected') {
            return [false, strtoupper($type) . " verification was rejected: {$record->rejection_reason}. Employee must re-upload."];
        }

        return [false, strtoupper($type) . ' document uploaded (' . $record->document_number_masked . '), waiting for human HR reviewer sign-off.'];
    }

    /**
     * @return array{0: bool, 1: ?string, 2: ?string}
     */
    private function validateDocumentFormat(string $type, ?string $normalized): array
    {
        if ($type === 'pan') {
            if (! $normalized || ! preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $normalized)) {
                return [false, 'Invalid Indian PAN format. Expected 10 characters like ABCDE1234F.', null];
            }

            return [true, null, substr($normalized, 0, 2) . 'XXXXX' . substr($normalized, -3)];
        }

        if ($type === 'aadhaar') {
            if (! $normalized || ! preg_match('/^[2-9][0-9]{11}$/', $normalized)) {
                return [false, 'Invalid Aadhaar number format. Expected 12 digits not starting with 0 or 1.', null];
            }

            return [true, null, 'XXXX-XXXX-' . substr($normalized, -4)];
        }

        return [true, null, $normalized ? substr($normalized, 0, 4) . '****' : 'DOCUMENT-ATTACHED'];
    }

    public function logEvent(
        string $organizationId,
        string $checklistId,
        ?string $itemId,
        string $userId,
        string $eventType,
        string $status,
        string $reason,
        ?string $actorId = null,
        array $metadata = []
    ): HrOnboardingPipelineLog {
        return HrOnboardingPipelineLog::create([
            'organization_id' => $organizationId,
            'checklist_id' => $checklistId,
            'checklist_item_id' => $itemId,
            'user_id' => $userId,
            'event_type' => $eventType,
            'status' => $status,
            'reason' => $reason,
            'actor_id' => $actorId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
