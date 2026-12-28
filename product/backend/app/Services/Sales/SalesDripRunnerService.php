<?php

namespace App\Services\Sales;

use App\Models\Sales\SalesDripEnrollment;
use App\Models\Sales\SalesMessage;

class SalesDripRunnerService
{
    public function __construct(
        private readonly SalesWhatsAppService $whatsApp,
    ) {}

    /**
     * Executes all due drip follow-up enrollments (optionally scoped to one organization).
     *
     * @return array{processed: int, sent: int, skipped_paused: int, completed: int}
     */
    public function runDue(?string $organizationId = null): array
    {
        $enrollments = SalesDripEnrollment::with(['sequence', 'lead', 'conversation'])
            ->where('status', 'active')
            ->where('next_run_at', '<=', now())
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->get();

        $processed = 0;
        $sent = 0;
        $skippedPaused = 0;
        $completed = 0;

        foreach ($enrollments as $enrollment) {
            $processed++;
            $sequence = $enrollment->sequence;
            $lead = $enrollment->lead;
            $conversation = $enrollment->conversation;

            if (! $sequence || ! $sequence->is_active || ! $lead) {
                $enrollment->update(['status' => 'paused']);
                continue;
            }

            // Respect human takeover or already-converted customer
            if (($conversation && $conversation->ai_paused) || $lead->status === 'converted') {
                $enrollment->update(['status' => 'paused']);
                $skippedPaused++;
                continue;
            }

            $steps = is_array($sequence->steps) ? $sequence->steps : [];
            $stepIndex = $enrollment->current_step_index;
            if (! isset($steps[$stepIndex])) {
                $enrollment->update(['status' => 'completed', 'next_run_at' => null]);
                $completed++;
                continue;
            }

            $step = $steps[$stepIndex];
            $body = str_replace(
                ['{name}', '{company}'],
                [$lead->name ?: 'there', $lead->company_name ?: 'your team'],
                (string) ($step['message_template'] ?? '')
            );

            $deliveryStatus = 'sent';
            $externalId = null;

            if (! empty($lead->phone) && ! app()->environment('testing')) {
                $res = $this->whatsApp->sendTextForOrganization(
                    $enrollment->organization_id,
                    $lead->phone,
                    $body
                );
                $deliveryStatus = $res['delivered'] ? 'sent' : 'failed';
                $externalId = $res['external_message_id'];
            }

            if ($conversation) {
                SalesMessage::create([
                    'organization_id' => $enrollment->organization_id,
                    'conversation_id' => $conversation->id,
                    'direction' => 'outbound',
                    'sender' => 'ai',
                    'body' => $body,
                    'external_message_id' => $externalId,
                    'status' => $deliveryStatus,
                    'metadata' => [
                        'drip_sequence_id' => $sequence->id,
                        'step_index' => $stepIndex,
                    ],
                ]);
                $conversation->update(['last_message_at' => now()]);
            }

            $lead->update(['last_contacted_at' => now()]);
            $sent++;

            $nextIndex = $stepIndex + 1;
            if (isset($steps[$nextIndex])) {
                $nextDelay = max(1, (int) ($steps[$nextIndex]['delay_minutes'] ?? 1440));
                $enrollment->update([
                    'current_step_index' => $nextIndex,
                    'last_sent_at' => now(),
                    'next_run_at' => now()->addMinutes($nextDelay),
                ]);
            } else {
                $enrollment->update([
                    'current_step_index' => $nextIndex,
                    'status' => 'completed',
                    'last_sent_at' => now(),
                    'next_run_at' => null,
                ]);
                $completed++;
            }
        }

        return [
            'processed' => $processed,
            'sent' => $sent,
            'skipped_paused' => $skippedPaused,
            'completed' => $completed,
        ];
    }
}
