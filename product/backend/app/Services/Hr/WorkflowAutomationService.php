<?php

namespace App\Services\Hr;

use App\Models\HrAutomationTask;
use App\Models\HrWorkflowDefinition;
use App\Models\HrWorkflowExecution;
use App\Models\HrWorkflowExecutionStep;
use Illuminate\Support\Collection;

class WorkflowAutomationService
{
    /**
     * Dispatches all active workflows for an organization matching the trigger event.
     * Enforces idempotency per (workflow_id, idempotency_key) so retries never duplicate side effects.
     *
     * @return Collection<int, HrWorkflowExecution>
     */
    public function dispatchEvent(
        string $organizationId,
        string $triggerEvent,
        string $baseIdempotencyKey,
        array $context = [],
        ?string $subjectType = null,
        ?string $subjectId = null
    ): Collection {
        $definitions = HrWorkflowDefinition::query()
            ->where('organization_id', $organizationId)
            ->where('trigger_event', $triggerEvent)
            ->where('is_active', true)
            ->get();

        $executions = collect();

        foreach ($definitions as $definition) {
            $key = substr("{$definition->id}:{$baseIdempotencyKey}", 0, 120);

            $existing = HrWorkflowExecution::query()
                ->with('steps')
                ->where('idempotency_key', $key)
                ->first();

            if ($existing) {
                $executions->push($existing);
                continue;
            }

            if (! $this->matchesConditions($definition->conditions_json ?? [], $context)) {
                $skipped = HrWorkflowExecution::create([
                    'organization_id' => $organizationId,
                    'workflow_definition_id' => $definition->id,
                    'trigger_event' => $triggerEvent,
                    'idempotency_key' => $key,
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'status' => 'skipped',
                    'started_at' => now(),
                    'completed_at' => now(),
                ]);
                $executions->push($skipped);
                continue;
            }

            $execution = HrWorkflowExecution::create([
                'organization_id' => $organizationId,
                'workflow_definition_id' => $definition->id,
                'trigger_event' => $triggerEvent,
                'idempotency_key' => $key,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'status' => 'running',
                'started_at' => now(),
            ]);

            $failed = false;
            $errorMsg = null;

            foreach ($definition->actions_json ?? [] as $index => $action) {
                $type = (string) ($action['type'] ?? 'unknown');
                try {
                    $output = $this->executeAction($organizationId, $execution, $action, $context);
                    HrWorkflowExecutionStep::create([
                        'execution_id' => $execution->id,
                        'step_index' => $index + 1,
                        'action_type' => $type,
                        'status' => 'completed',
                        'output_json' => $output,
                        'executed_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    $failed = true;
                    $errorMsg = $e->getMessage();
                    HrWorkflowExecutionStep::create([
                        'execution_id' => $execution->id,
                        'step_index' => $index + 1,
                        'action_type' => $type,
                        'status' => 'failed',
                        'error_message' => $errorMsg,
                        'executed_at' => now(),
                    ]);
                    break;
                }
            }

            $execution->update([
                'status' => $failed ? 'failed' : 'completed',
                'error_message' => $errorMsg,
                'completed_at' => now(),
            ]);

            $executions->push($execution->fresh('steps'));
        }

        return $executions;
    }

    private function matchesConditions(array $conditions, array $context): bool
    {
        foreach ($conditions as $key => $expected) {
            if ($expected === null || $expected === '') {
                continue;
            }
            $actual = $context[$key] ?? null;
            if (is_array($expected)) {
                if (! in_array($actual, $expected, true)) {
                    return false;
                }
            } elseif ((string) $actual !== (string) $expected) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function executeAction(string $organizationId, HrWorkflowExecution $execution, array $action, array $context): array
    {
        $type = $action['type'] ?? 'log_notification';

        return match ($type) {
            'create_task' => $this->createAutomationTask($organizationId, $execution, $action, $context),
            'log_notification' => [
                'channel' => $action['channel'] ?? 'email',
                'recipient' => $action['recipient'] ?? ($context['recipient_email'] ?? 'hr-team'),
                'message' => $this->interpolate((string) ($action['message'] ?? 'Workflow notification triggered.'), $context),
                'dispatched_at' => now()->toIso8601String(),
            ],
            default => throw new \RuntimeException("Unsupported workflow action type: {$type}"),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function createAutomationTask(string $organizationId, HrWorkflowExecution $execution, array $action, array $context): array
    {
        $task = HrAutomationTask::create([
            'organization_id' => $organizationId,
            'execution_id' => $execution->id,
            'assigned_to_user_id' => $action['assigned_to_user_id'] ?? ($context['recruiter_id'] ?? null),
            'title' => $this->interpolate((string) ($action['title'] ?? 'Follow up on HR workflow event'), $context),
            'description' => $this->interpolate((string) ($action['description'] ?? ''), $context),
            'status' => 'open',
            'due_at' => now()->addHours((int) ($action['sla_hours'] ?? 24)),
        ]);

        return ['task_id' => $task->id, 'title' => $task->title, 'due_at' => $task->due_at?->toIso8601String()];
    }

    private function interpolate(string $template, array $context): string
    {
        foreach ($context as $k => $v) {
            if (is_scalar($v)) {
                $template = str_replace('{{' . $k . '}}', (string) $v, $template);
            }
        }

        return $template;
    }
}
