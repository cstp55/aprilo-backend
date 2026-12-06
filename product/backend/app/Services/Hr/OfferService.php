<?php

namespace App\Services\Hr;

use App\Models\HrApplication;
use App\Models\HrOffer;
use App\Models\HrOfferApproval;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OfferService
{
    public function __construct(
        private readonly RecruitmentPipelineService $pipeline
    ) {}

    public function createDraft(HrApplication $application, array $data, User $creator): HrOffer
    {
        return DB::transaction(function () use ($application, $data, $creator) {
            $offerNumber = $this->generateOfferNumber($application->organization_id);

            $offer = HrOffer::create([
                'organization_id' => $application->organization_id,
                'application_id' => $application->id,
                'template_id' => $data['template_id'] ?? null,
                'offer_number' => $offerNumber,
                'designation' => trim($data['designation']),
                'compensation_json' => $data['compensation_json'],
                'currency' => strtoupper($data['currency'] ?? 'INR'),
                'joining_date' => $data['joining_date'],
                'reporting_manager_id' => $data['reporting_manager_id'] ?? null,
                'employment_type' => $data['employment_type'] ?? 'full_time',
                'expires_at' => $data['expires_at'] ?? now()->addDays(7),
                'revision_number' => 1,
                'status' => 'draft',
                'created_by' => $creator->id,
            ]);

            $this->pipeline->transitionStage(
                $application,
                'offer_drafted',
                $creator,
                "Offer {$offerNumber} drafted"
            );

            return $offer->load(['application.candidate:id,name,email', 'approvals']);
        });
    }

    public function submitForApproval(HrOffer $offer): HrOffer
    {
        if (! in_array($offer->status, ['draft'], true)) {
            throw ValidationException::withMessages([
                'status' => ["Only draft offers can be submitted for approval (current: {$offer->status})."],
            ]);
        }

        $offer->update(['status' => 'pending_approval']);

        return $offer->fresh();
    }

    public function decideApproval(HrOffer $offer, string $decision, User $approver, ?string $comments = null): HrOffer
    {
        if ($offer->status !== 'pending_approval') {
            throw ValidationException::withMessages([
                'status' => ['Offer must be in pending_approval status to be approved or rejected.'],
            ]);
        }

        return DB::transaction(function () use ($offer, $decision, $approver, $comments) {
            HrOfferApproval::create([
                'offer_id' => $offer->id,
                'approver_user_id' => $approver->id,
                'decision' => $decision,
                'comments' => $comments,
                'decided_at' => now(),
            ]);

            if ($decision === 'approved') {
                $offer->update([
                    'status' => 'approved',
                    'approved_by' => $approver->id,
                    'approved_at' => now(),
                ]);
            } else {
                $offer->update([
                    'status' => 'draft',
                    'revision_number' => (int) $offer->revision_number + 1,
                ]);
            }

            return $offer->fresh(['approvals.approver:id,name,email']);
        });
    }

    /**
     * PRD v2.0 Section 4.8: An offer MUST NOT be sent until authorized by a designated approver.
     */
    public function sendOffer(HrOffer $offer, User $actor): HrOffer
    {
        if ($offer->status !== 'approved' || ! $offer->approved_by) {
            throw ValidationException::withMessages([
                'approval' => ['Offer cannot be sent until approved by an authorized approver.'],
            ]);
        }

        return DB::transaction(function () use ($offer, $actor) {
            $offer->update([
                'status' => 'sent',
                'acceptance_token' => $offer->acceptance_token ?: Str::random(48),
                'sent_at' => now(),
            ]);

            $this->pipeline->transitionStage(
                $offer->application,
                'offer_sent',
                $actor,
                "Approved offer {$offer->offer_number} sent to candidate"
            );

            return $offer->fresh();
        });
    }

    public function respondByToken(string $token, string $decision, ?string $notes = null): HrOffer
    {
        $offer = HrOffer::query()
            ->with(['application.candidate', 'organization'])
            ->where('acceptance_token', $token)
            ->firstOrFail();

        if ($offer->status !== 'sent') {
            throw ValidationException::withMessages([
                'offer' => ["This offer is no longer open for response (status: {$offer->status})."],
            ]);
        }

        if ($offer->expires_at && $offer->expires_at->isPast()) {
            $offer->update(['status' => 'expired']);
            throw ValidationException::withMessages([
                'offer' => ['This offer has expired. Please contact HR for a revised offer.'],
            ]);
        }

        return DB::transaction(function () use ($offer, $decision, $notes) {
            $accepted = $decision === 'accept';

            $offer->update([
                'status' => $accepted ? 'accepted' : 'declined',
                'responded_at' => now(),
                'candidate_response_notes' => $notes,
            ]);

            $application = $offer->application;
            $fromStage = $application->stage;
            $toStage = $accepted ? 'offer_accepted' : 'withdrawn';

            $application->update(['stage' => $toStage]);

            \App\Models\HrApplicationStageHistory::create([
                'application_id' => $application->id,
                'from_stage' => $fromStage,
                'to_stage' => $toStage,
                'changed_by' => null,
                'reason' => $accepted
                    ? "Candidate accepted offer {$offer->offer_number}"
                    : "Candidate declined offer {$offer->offer_number}" . ($notes ? ": {$notes}" : ''),
                'metadata' => ['offer_id' => $offer->id, 'actor' => 'external_candidate'],
                'changed_at' => now(),
            ]);

            return $offer->fresh();
        });
    }

    private function generateOfferNumber(string $organizationId): string
    {
        $year = now()->format('Y');
        $count = HrOffer::where('organization_id', $organizationId)->count() + 1;

        do {
            $num = sprintf('OFR-%s-%04d', $year, $count);
            $exists = HrOffer::where('offer_number', $num)->exists();
            $count++;
        } while ($exists);

        return $num;
    }
}
