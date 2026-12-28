<?php

namespace App\Services\Sales;

use App\Models\Sales\SalesQualificationFlow;
use Illuminate\Support\Facades\Http;

class HybridQualifierService
{
    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @param  array<string, string>  $currentExtracted
     * @return array<string, mixed>
     */
    public function evaluate(
        SalesQualificationFlow $flow,
        array $history,
        string $latestMessage,
        array $currentExtracted,
        bool $aiPaused
    ): array {
        if ($aiPaused) {
            return [
                'skipped' => true,
                'reply_text' => '',
                'extracted_fields' => $currentExtracted,
                'lead_score' => 0,
                'score_tier' => 'cold',
                'next_step' => 'human_handoff',
                'should_handoff' => false,
                'ai_summary' => 'AI paused — human rep owns this conversation.',
                'estimated_value' => 0,
            ];
        }

        $fields = is_array($flow->required_fields) ? $flow->required_fields : [];
        $missingBefore = array_values(array_filter(
            $fields,
            fn (array $f): bool => ! empty($f['required']) && empty($currentExtracted[$f['key']] ?? null)
        ));

        if (count($history) === 0 && mb_strlen(trim($latestMessage)) < 4) {
            return [
                'skipped' => false,
                'reply_text' => $flow->greeting_text,
                'extracted_fields' => $currentExtracted,
                'lead_score' => 10,
                'score_tier' => 'cold',
                'next_step' => $missingBefore[0]['key'] ?? 'discovery',
                'should_handoff' => false,
                'ai_summary' => 'Initial greeting sent.',
                'estimated_value' => 0,
            ];
        }

        $llmResult = $this->tryGemini($flow, $fields, $currentExtracted, $missingBefore[0] ?? null, $history, $latestMessage)
            ?? $this->runHeuristic($flow, $fields, $currentExtracted, $missingBefore[0] ?? null, $latestMessage);

        $merged = array_merge($currentExtracted, $llmResult['extracted_fields']);
        $score = $this->computeScore($fields, $merged, $llmResult['intent_signal']);
        $tier = $score >= $flow->hot_threshold
            ? 'hot'
            : ($score >= $flow->warm_threshold ? 'warm' : 'cold');

        $missingAfter = array_values(array_filter(
            $fields,
            fn (array $f): bool => ! empty($f['required']) && empty($merged[$f['key']] ?? null)
        ));

        $shouldHandoff = (bool) ($llmResult['request_human'] || count($missingAfter) === 0);
        $nextStep = $shouldHandoff
            ? 'qualified_handoff'
            : ($missingAfter[0]['key'] ?? 'qualifying');

        $replyText = ($shouldHandoff && count($missingAfter) === 0)
            ? $flow->handoff_message
            : $llmResult['reply_text'];

        return [
            'skipped' => false,
            'reply_text' => $replyText,
            'extracted_fields' => $merged,
            'lead_score' => $score,
            'score_tier' => $tier,
            'next_step' => $nextStep,
            'should_handoff' => $shouldHandoff,
            'ai_summary' => $llmResult['summary'],
            'estimated_value' => (int) $llmResult['estimated_value'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, string>  $extracted
     */
    private function computeScore(array $fields, array $extracted, string $intentSignal): int
    {
        $score = 0;
        foreach ($fields as $field) {
            $key = $field['key'] ?? '';
            if ($key !== '' && ! empty(trim((string) ($extracted[$key] ?? '')))) {
                $score += (int) ($field['weight'] ?? 20);
            }
        }
        $score += match ($intentSignal) {
            'high' => 15,
            'medium' => 5,
            default => 0,
        };

        return max(0, min(100, $score));
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, string>  $currentExtracted
     * @param  array<string, mixed>|null  $nextMissing
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<string, mixed>|null
     */
    private function tryGemini(
        SalesQualificationFlow $flow,
        array $fields,
        array $currentExtracted,
        ?array $nextMissing,
        array $history,
        string $latestMessage
    ): ?array {
        $apiKey = config('services.gemini.api_key') ?: env('GEMINI_API_KEY');
        if (! $apiKey || app()->environment('testing')) {
            return null;
        }

        $model = config('services.gemini.model') ?: 'gemini-2.5-flash';
        $prompt = implode("\n", [
            $flow->system_prompt,
            'Return ONLY valid JSON: {"reply_text": string, "extracted_fields": object, "intent_signal": "high"|"medium"|"low", "request_human": boolean, "estimated_value": integer, "summary": string}',
            'Target fields: '.json_encode($fields),
            'Already extracted: '.json_encode($currentExtracted),
            'Next missing field: '.($nextMissing ? json_encode($nextMissing) : 'None — send handoff message'),
            'History: '.json_encode(array_slice($history, -8)),
            'Latest lead message: '.$latestMessage,
        ]);

        try {
            $response = Http::timeout(10)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'responseMimeType' => 'application/json',
                    ],
                ]
            );

            if (! $response->successful()) {
                return null;
            }

            $text = $response->json('candidates.0.content.parts.0.text');
            $decoded = is_string($text) ? json_decode($text, true) : null;
            if (! is_array($decoded) || empty($decoded['reply_text'])) {
                return null;
            }

            return [
                'reply_text' => (string) $decoded['reply_text'],
                'extracted_fields' => is_array($decoded['extracted_fields'] ?? null) ? $decoded['extracted_fields'] : [],
                'intent_signal' => in_array($decoded['intent_signal'] ?? 'medium', ['high', 'medium', 'low'], true)
                    ? $decoded['intent_signal']
                    : 'medium',
                'request_human' => (bool) ($decoded['request_human'] ?? false),
                'estimated_value' => max(0, (int) ($decoded['estimated_value'] ?? 0)),
                'summary' => (string) ($decoded['summary'] ?? ''),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, string>  $currentExtracted
     * @param  array<string, mixed>|null  $nextMissing
     * @return array<string, mixed>
     */
    private function runHeuristic(
        SalesQualificationFlow $flow,
        array $fields,
        array $currentExtracted,
        ?array $nextMissing,
        string $latestMessage
    ): array {
        $text = trim($latestMessage);
        $lower = mb_strtolower($text);
        $extracted = $currentExtracted;
        $fieldKeys = array_column($fields, 'key');

        $requestHuman = (bool) preg_match('/\b(human|agent|representative|call me|speak to someone|manager|sales rep)\b/i', $lower);

        if (in_array('budget', $fieldKeys, true) && preg_match('/(?:₹|rs\.?|inr|\$|usd)\s?[\d,.]+(?:\s?(?:k|lakh|lakhs|l|cr|m))?|\b\d+(?:\.\d+)?\s?(?:k|lakh|lakhs|l)\b/i', $text, $m)) {
            $extracted['budget'] = trim($m[0]);
        }

        if (in_array('quantity', $fieldKeys, true) && preg_match('/\b(\d+)\s?(?:units?|pcs|pieces|items?|boxes|packs)\b/i', $text, $m)) {
            $extracted['quantity'] = trim($m[0]);
        }

        if (in_array('timeline', $fieldKeys, true) && preg_match('/\b(asap|immediately|urgent|today|tomorrow|this week|next week|this month|\d+\s?(?:days?|weeks?|months?))\b/i', $text, $m)) {
            $extracted['timeline'] = trim($m[0]);
        }

        if (in_array('company', $fieldKeys, true) && preg_match('/\b(?:from|at|company is|we are)\s+([A-Z][A-Za-z0-9&\s]{1,28})/', $text, $m)) {
            $extracted['company'] = rtrim(trim($m[1]), '.,!?');
        }

        if (in_array('city', $fieldKeys, true) && preg_match('/\b(?:in|to|from|city|pincode)\s+([A-Z][a-z]+(?:\s[A-Z][a-z]+)?|\d{6})\b/', $text, $m)) {
            $extracted['city'] = trim($m[1]);
        }

        if ($nextMissing && empty($extracted[$nextMissing['key']] ?? null) && mb_strlen($text) >= 2 && ! $requestHuman) {
            $extracted[$nextMissing['key']] = mb_substr($text, 0, 120);
        }

        $remaining = array_values(array_filter(
            $fields,
            fn (array $f): bool => ! empty($f['required']) && empty($extracted[$f['key']] ?? null)
        ));

        $replyText = ($requestHuman || count($remaining) === 0)
            ? $flow->handoff_message
            : 'Got it, thanks! '.($remaining[0]['question'] ?? 'Could you share a bit more detail?');

        $estimatedValue = 0;
        if (! empty($extracted['budget'])) {
            $num = (float) preg_replace('/[^0-9.]/', '', $extracted['budget']);
            if ($num > 0) {
                if (preg_match('/lakh|l\b/i', $extracted['budget'])) {
                    $estimatedValue = (int) round($num * 100000);
                } elseif (preg_match('/k\b/i', $extracted['budget'])) {
                    $estimatedValue = (int) round($num * 1000);
                } else {
                    $estimatedValue = (int) round($num);
                }
            }
        }

        $intentSignal = ($requestHuman || preg_match('/\b(asap|urgent|immediately|buy|purchase|quote|pricing|demo|bulk)\b/i', $lower))
            ? 'high'
            : (count($remaining) <= 1 ? 'medium' : 'low');

        $parts = [];
        foreach ($extracted as $k => $v) {
            $parts[] = "{$k}: {$v}";
        }

        return [
            'reply_text' => $replyText,
            'extracted_fields' => $extracted,
            'intent_signal' => $intentSignal,
            'request_human' => $requestHuman,
            'estimated_value' => $estimatedValue,
            'summary' => count($parts) > 0 ? 'Qualified details — '.implode(' | ', $parts) : 'Initial inbound inquiry received.',
        ];
    }
}
