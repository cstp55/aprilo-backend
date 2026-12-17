<?php

namespace App\Services\Hr;

use App\Models\HrApplication;
use App\Models\HrInterview;
use App\Models\HrInterviewer;
use App\Models\HrInterviewFeedback;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InterviewService
{
    public function __construct(
        private readonly RecruitmentPipelineService $pipeline
    ) {}

    public function schedule(HrApplication $application, array $data, User $actor): HrInterview
    {
        return DB::transaction(function () use ($application, $data, $actor) {
            $roundNumber = $data['round_number']
                ?? (HrInterview::where('application_id', $application->id)->count() + 1);

            $timezone = $data['timezone'] ?? 'Asia/Kolkata';
            $scheduledUtc = Carbon::parse($data['scheduled_at'], $timezone)->utc();

            $roundType = array_key_exists((string) ($data['round_type'] ?? ''), HrInterview::ROUND_TYPES)
                ? (string) $data['round_type']
                : 'technical_round';

            $defaultMode = match ($roundType) {
                'f2f_round' => 'in_person',
                'virtual_round', 'ai_round' => 'video',
                default => 'video',
            };

            $roundName = trim((string) ($data['round_name'] ?? ''));
            if ($roundName === '') {
                $roundName = HrInterview::roundTypeLabel($roundType) . ' #' . $roundNumber;
            }

            $interview = HrInterview::create([
                'organization_id' => $application->organization_id,
                'application_id' => $application->id,
                'round_name' => $roundName,
                'round_type' => $roundType,
                'round_number' => $roundNumber,
                'mode' => $data['mode'] ?? $defaultMode,
                'meeting_link' => $data['meeting_link'] ?? null,
                'location' => $data['location'] ?? null,
                'scheduled_at' => $scheduledUtc,
                'duration_minutes' => $data['duration_minutes'] ?? 45,
                'timezone' => $timezone,
                'status' => 'scheduled',
                'outcome' => 'pending',
                'created_by' => $actor->id,
            ]);

            $requestedIds = array_values(array_unique($data['interviewer_ids'] ?? []));
            $validIdSet = User::query()
                ->where('organization_id', $application->organization_id)
                ->whereIn('id', $requestedIds)
                ->pluck('id')
                ->flip();

            $orderedValidIds = array_values(array_filter(
                $requestedIds,
                fn ($id) => $validIdSet->has($id)
            ));

            foreach ($orderedValidIds as $index => $interviewerId) {
                HrInterviewer::firstOrCreate(
                    [
                        'interview_id' => $interview->id,
                        'user_id' => $interviewerId,
                    ],
                    [
                        'role' => $index === 0 ? 'lead' : 'panel',
                    ]
                );
            }

            if (in_array($application->stage, ['applied', 'resume_processing', 'screening', 'shortlisted'], true)) {
                $this->pipeline->transitionStage(
                    $application,
                    'interview_scheduled',
                    $actor,
                    "Scheduled {$interview->round_name} (" . HrInterview::roundTypeLabel($roundType) . ", {$scheduledUtc->toIso8601String()})"
                );
            }

            return $interview->load(['interviewers.user.hrProfile.department', 'application.candidate:id,name,email']);
        });
    }

    public function update(HrInterview $interview, array $data): HrInterview
    {
        $updates = [];

        if (isset($data['scheduled_at'])) {
            $tz = $data['timezone'] ?? $interview->timezone ?? 'Asia/Kolkata';
            $updates['scheduled_at'] = Carbon::parse($data['scheduled_at'], $tz)->utc();
            $updates['timezone'] = $tz;
            $updates['status'] = $data['status'] ?? 'rescheduled';
        }

        foreach (['round_name', 'round_type', 'mode', 'meeting_link', 'location', 'duration_minutes', 'status', 'outcome'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }

        $interview->update($updates);

        if (array_key_exists('interviewer_ids', $data) && is_array($data['interviewer_ids'])) {
            $requestedIds = array_values(array_unique($data['interviewer_ids']));
            $validIdSet = User::query()
                ->where('organization_id', $interview->organization_id)
                ->whereIn('id', $requestedIds)
                ->pluck('id')
                ->flip();
            $validIds = array_values(array_filter($requestedIds, fn ($id) => $validIdSet->has($id)));

            HrInterviewer::query()
                ->where('interview_id', $interview->id)
                ->whereNotIn('user_id', $validIds)
                ->delete();

            foreach ($validIds as $index => $interviewerId) {
                HrInterviewer::updateOrCreate(
                    ['interview_id' => $interview->id, 'user_id' => $interviewerId],
                    ['role' => $index === 0 ? 'lead' : 'panel']
                );
            }
        }

        return $interview->fresh(['interviewers.user.hrProfile.department', 'feedback.interviewer:id,name,email']);
    }

    public function submitFeedback(HrInterview $interview, array $data, User $interviewer): HrInterviewFeedback
    {
        return DB::transaction(function () use ($interview, $data, $interviewer) {
            $feedback = HrInterviewFeedback::updateOrCreate(
                [
                    'interview_id' => $interview->id,
                    'interviewer_user_id' => $interviewer->id,
                ],
                [
                    'overall_rating' => (int) $data['overall_rating'],
                    'scorecard_json' => $data['scorecard_json'] ?? null,
                    'recommendation' => $data['recommendation'],
                    'strengths' => $data['strengths'] ?? null,
                    'concerns' => $data['concerns'] ?? null,
                    'submitted_at' => now(),
                ]
            );

            $outcome = match ($data['recommendation']) {
                'strong_yes' => 'strong_yes',
                'yes' => 'pass',
                'no', 'strong_no' => 'fail',
                default => 'no_decision',
            };

            $interview->update([
                'status' => 'completed',
                'outcome' => $outcome,
            ]);

            return $feedback->fresh(['interviewer:id,name,email']);
        });
    }
}
