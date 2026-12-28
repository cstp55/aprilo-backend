<?php

namespace App\Services\Sales;

use App\Models\Sales\SalesAutomationRule;
use App\Models\Sales\SalesDeal;
use App\Models\Sales\SalesMessage;
use App\Models\Sales\SalesPipelineStage;

class SalesAutomationEngine
{
    public function __construct(
        private readonly SalesWhatsAppService $whatsApp,
        private readonly SalesWebhookDispatcher $webhooks,
    ) {}

    /**
     * Evaluates all active automation rules for a given trigger event and executes matching actions.
     *
     * @param  array<string, mixed>  $context
     * @return array{matched_rules: int, actions_executed: int}
     */
    public function evaluate(string $organizationId, string $triggerEvent, array $context): array
    {
        $rules = SalesAutomationRule::where('organization_id', $organizationId)
            ->where('trigger_event', $triggerEvent)
            ->where('is_active', true)
            ->get();

        $matched = 0;
        $executed = 0;

        foreach ($rules as $rule) {
            if (! $this->matchesConditions($rule->conditions ?? [], $context)) {
                continue;
            }

            $matched++;
            foreach ($rule->actions ?? [] as $action) {
                $this->executeAction($organizationId, $action, $context);
                $executed++;
            }

            $rule->increment('executions_count');
            $rule->update(['last_triggered_at' => now()]);
        }

        return [
            'matched_rules' => $matched,
            'actions_executed' => $executed,
        ];
    }

    /**
     * @param  array<int, array{field?: string, operator?: string, value?: mixed}>  $conditions
     * @param  array<string, mixed>  $context
     */
    private function matchesConditions(array $conditions, array $context): bool
    {
        foreach ($conditions as $cond) {
            $field = (string) ($cond['field'] ?? '');
            $op = (string) ($cond['operator'] ?? 'eq');
            $expected = $cond['value'] ?? null;
            $actual = $context[$field] ?? null;

            $ok = match ($op) {
                'gte' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
                'lte' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
                'neq' => (string) $actual !== (string) $expected,
                'contains' => is_string($actual) && is_string($expected) && str_contains(strtolower($actual), strtolower($expected)),
                default => strtolower((string) $actual) === strtolower((string) $expected),
            };

            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array{type?: string, config?: array<string, mixed>}  $action
     * @param  array<string, mixed>  $context
     */
    private function executeAction(string $organizationId, array $action, array $context): void
    {
        $type = (string) ($action['type'] ?? '');
        $config = is_array($action['config'] ?? null) ? $action['config'] : [];

        if ($type === 'move_stage' && ! empty($context['deal_id']) && ! empty($config['stage_slug'])) {
            $stage = SalesPipelineStage::where('organization_id', $organizationId)
                ->where('slug', $config['stage_slug'])
                ->first();
            if ($stage) {
                SalesDeal::where('organization_id', $organizationId)
                    ->where('id', $context['deal_id'])
                    ->update(['stage_id' => $stage->id]);
            }
            return;
        }

        if ($type === 'send_whatsapp' && ! empty($config['message'])) {
            $body = str_replace(
                ['{name}', '{order_total}'],
                [(string) ($context['name'] ?? 'there'), (string) ($context['order_value'] ?? '')],
                (string) $config['message']
            );

            if (! empty($context['phone']) && ! app()->environment('testing')) {
                $this->whatsApp->sendTextForOrganization($organizationId, (string) $context['phone'], $body);
            }

            if (! empty($context['conversation_id'])) {
                SalesMessage::create([
                    'organization_id' => $organizationId,
                    'conversation_id' => (string) $context['conversation_id'],
                    'direction' => 'outbound',
                    'sender' => 'ai',
                    'body' => $body,
                    'status' => 'sent',
                    'metadata' => ['source' => 'automation_rule'],
                ]);
            }
            return;
        }

        if ($type === 'notify_webhook') {
            $event = (string) ($config['event'] ?? 'lead.qualified');
            $this->webhooks->dispatch($organizationId, $event, $context);
        }
    }
}
