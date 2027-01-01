<?php

namespace App\Services\AI;

use App\Models\Organization;
use App\Models\OrganizationSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiAiProvider implements AiProviderInterface
{
    public function generateAnswer(string $question, array $context, array $policy = []): array
    {
        $settings = $policy['settings'] ?? ($policy['organization']?->settings ?? $this->getSettings());
        $orgDetails = trim($settings->organization_details ?? '');
        $queryLanguage = $this->detectQueryLanguage($question);

        // Strict context enforcement: if active, no retrieved documents, AND no organization metadata, fail back immediately
        if ($settings->strict_context_enforcement && empty($context) && empty($orgDetails)) {
            return [
                'answer_text' => 'I cannot confirm this from approved sources yet. Please escalate to support.',
                'answer_status' => 'fallback',
                'confidence_label' => 'low',
                'sources' => [],
            ];
        }

        // Include up to top 5 retrieved RAG chunks with full paragraph context (up to 1200 UTF-8 chars each)
        $slicedContext = array_values(array_slice($context, 0, 5));
        $contextText = '';
        $sources = [];

        foreach ($slicedContext as $index => $item) {
            $label = '[' . ($index + 1) . ']';
            $docTitle = $item['source']->title ?? 'Knowledge Document';
            $rawChunkText = $item['chunk']->chunk_text ?? ($item['excerpt'] ?? '');
            $excerpt = $this->cleanExcerpt((string) $rawChunkText);
            if (mb_strlen($excerpt) > 1200) {
                $excerpt = mb_substr($excerpt, 0, 1200) . '...';
            }

            $contextText .= "{$label} Document Title: {$docTitle}\n";
            $contextText .= "Content: {$excerpt}\n\n";

            $sources[] = [
                'source' => $item['source'] ?? null,
                'chunk' => $item['chunk'] ?? null,
                'citation_label' => $label,
                'score' => $item['score'] ?? 0,
                'semantic_score' => $item['semantic_score'] ?? 0,
                'lexical_score' => $item['lexical_score'] ?? 0,
                'excerpt' => mb_strlen($excerpt) > 320 ? (mb_substr($excerpt, 0, 320) . '...') : $excerpt,
            ];
        }

        // Resolve System Instruction prompt based on template or custom value
        $systemPrompt = $this->getSystemPromptFromTemplate($settings);
        $eligibility = trim($settings->eligibility_criteria ?? '');

        if (!empty($policy['instruction'])) {
            $systemPrompt .= "\n" . trim((string) $policy['instruction']);
        }

        $languageDirective = "CRITICAL LANGUAGE RULE: The user's query is written in {$queryLanguage}. "
            . "You MUST write your ENTIRE response in {$queryLanguage} (unless the user explicitly asks you to translate into another language). "
            . "If the user asks in English, you MUST reply strictly in English — even if the Knowledge Base documents, Organization Context, or System Instructions contain another language (accurately translate any relevant retrieved facts into {$queryLanguage}).";

        $prompt = "System Instructions:\n{$systemPrompt}\n\n";
        $prompt .= "{$languageDirective}\n\n";

        if (!empty($orgDetails)) {
            $prompt .= "Organization Context & Services:\n{$orgDetails}\n\n";
        }
        if (!empty($eligibility)) {
            $prompt .= "Role Limitations, Guardrails & Policies:\n{$eligibility}\n\n";
        }

        if (!empty($contextText)) {
            $prompt .= "--- RETRIEVED RAG KNOWLEDGE BASE CONTEXT (PRIMARY SOURCE OF TRUTH) ---\n{$contextText}\n";
        }

        $prompt .= "Rules for Response:\n";
        $prompt .= "- ALWAYS reply in {$queryLanguage}, matching the language of the user's question.\n";
        $prompt .= "- Ground your answer strictly in the RETRIEVED RAG KNOWLEDGE BASE CONTEXT and Organization Context above.\n";
        if (!empty($slicedContext)) {
            $prompt .= "- Prioritize the retrieved Knowledge Base passages over generic assumptions, and cite referenced passages using bracketed numbers like [1], [2].\n";
        }
        if ($settings->strict_context_enforcement) {
            $prompt .= "- Do not invent facts, pricing, policies, or credentials not supported by the provided context.\n";
            $prompt .= "- If a specific fact is not present in the Knowledge Base or Organization Context, state clearly what cannot be confirmed and offer to connect with a live human support agent.\n";
        }
        $prompt .= "- Follow the persona, style, and tone specified in the System Instructions.\n\n";

        $prompt .= "--- USER QUESTION ({$queryLanguage}) ---\n{$question}\n\n";
        $prompt .= "Answer (in {$queryLanguage}):";

        $apiKey = trim((string) ($settings->gemini_api_key ?: env('GEMINI_API_KEY', '')));
        $configuredModel = trim((string) ($settings->gemini_model ?: env('GEMINI_MODEL', 'gemini-2.5-flash')));

        // Build resilient model fallback list (handles retired gemini-1.5-flash rows in DB)
        $candidateModels = array_values(array_unique(array_filter([
            in_array($configuredModel, ['gemini-1.5-flash', 'gemini-1.5-flash-latest', ''], true) ? 'gemini-2.5-flash' : $configuredModel,
            'gemini-2.5-flash',
            'gemini-2.0-flash',
        ])));

        $answerText = '';
        $answerStatus = 'answered';
        $promptTokens = 0;
        $candidatesTokens = 0;
        $totalTokens = 0;

        if ($apiKey !== '') {
            foreach ($candidateModels as $model) {
                try {
                    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

                    $response = Http::timeout(15)
                        ->withoutVerifying()
                        ->withHeaders([
                            'Content-Type' => 'application/json',
                            'X-goog-api-key' => $apiKey,
                        ])
                        ->post($url, [
                            'system_instruction' => [
                                'parts' => [
                                    ['text' => $systemPrompt . "\n\n" . $languageDirective],
                                ],
                            ],
                            'contents' => [
                                [
                                    'parts' => [
                                        ['text' => $prompt],
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.2,
                            ],
                        ]);

                    if ($response->successful()) {
                        $json = $response->json();
                        $generatedText = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
                        if (trim($generatedText) !== '') {
                            $answerText = trim($generatedText);
                            if (str_contains($answerText, 'I cannot confirm this from approved sources')) {
                                $answerStatus = 'fallback';
                            }
                            $promptTokens = (int) ($json['usageMetadata']['promptTokenCount'] ?? 0);
                            $candidatesTokens = (int) ($json['usageMetadata']['candidatesTokenCount'] ?? 0);
                            $totalTokens = (int) ($json['usageMetadata']['totalTokenCount'] ?? ($promptTokens + $candidatesTokens));
                            break;
                        }
                    } else {
                        Log::warning("Gemini API ({$model}) request failed: " . $response->status() . ' ' . $response->body());
                        // Only retry next model on 404 (retired/unknown model) or 503
                        if (!in_array($response->status(), [404, 503], true)) {
                            break;
                        }
                    }
                } catch (\Exception $e) {
                    Log::error("Exception calling Gemini ({$model}): " . $e->getMessage());
                }
            }
        }

        // Fallback generator if Gemini API key is missing or unreachable
        if (empty($answerText)) {
            $answerText = $this->generateOfflineAnswerFromMetadata($question, $orgDetails, $settings, $slicedContext);
            $answerStatus = empty($slicedContext) && empty($orgDetails) ? 'fallback' : 'answered';
        }

        if ($totalTokens === 0) {
            $promptTokens = max(1, (int) round(strlen($prompt) / 4));
            $candidatesTokens = max(1, (int) round(strlen($answerText) / 4));
            $totalTokens = $promptTokens + $candidatesTokens;
        }

        $maxSimilarity = 0.0;
        $maxHybrid = 0.0;
        foreach ($slicedContext as $item) {
            $sim = (float) ($item['semantic_score'] ?? 0.0);
            $hyb = (float) ($item['score'] ?? 0.0);
            if ($sim > $maxSimilarity) {
                $maxSimilarity = $sim;
            }
            if ($hyb > $maxHybrid) {
                $maxHybrid = $hyb;
            }
        }

        $confidenceLabel = 'low';
        if ($answerStatus !== 'fallback' && !empty($slicedContext)) {
            if ($maxSimilarity >= 0.78 || $maxHybrid >= 0.65) {
                $confidenceLabel = 'high';
            } elseif ($maxSimilarity >= 0.60 || $maxHybrid >= 0.25) {
                $confidenceLabel = 'medium';
            }
        }

        return [
            'answer_text' => $answerText,
            'answer_status' => $answerStatus,
            'confidence_label' => $confidenceLabel,
            'sources' => $sources,
            'token_usage' => [
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $candidatesTokens,
                'total_tokens' => $totalTokens,
            ],
        ];
    }

    public function createEmbedding(string $text, ?string $organizationId = null): array
    {
        $cleanText = trim($text);
        if ($cleanText === '') {
            return [];
        }

        $settings = $organizationId
            ? (OrganizationSetting::where('organization_id', $organizationId)->first() ?? $this->getSettings())
            : $this->getSettings();

        $apiKey = trim((string) ($settings->gemini_api_key ?: env('GEMINI_API_KEY', '')));
        if ($apiKey === '') {
            return [];
        }

        $embeddingModels = ['text-embedding-004', 'gemini-embedding-001'];

        foreach ($embeddingModels as $model) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:embedContent";
                $response = Http::timeout(10)
                    ->withoutVerifying()
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'X-goog-api-key' => $apiKey,
                    ])
                    ->post($url, [
                        'model' => "models/{$model}",
                        'content' => [
                            'parts' => [
                                ['text' => mb_substr($cleanText, 0, 8000)],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $values = $json['embedding']['values'] ?? [];
                    if (!empty($values)) {
                        return $values;
                    }
                } else {
                    Log::warning("Gemini Embedding API ({$model}) failed: " . $response->status() . ' ' . $response->body());
                    if ($response->status() !== 404) {
                        break;
                    }
                }
            } catch (\Exception $e) {
                Log::error("Exception calling Gemini Embedding ({$model}): " . $e->getMessage());
            }
        }

        return [];
    }

    public function classifySensitivity(string $question): array
    {
        return ['status' => 'normal', 'reason' => 'gemini_classifier_not_implemented'];
    }

    /**
     * Detect the language of the user's query so Gemini responds in the exact query language.
     */
    public function detectQueryLanguage(string $question): string
    {
        $q = trim($question);
        if ($q === '') {
            return 'English';
        }

        // Explicit language request override (e.g. "answer in Hindi", "reply in English")
        if (preg_match('/\b(?:in|into)\s+(english|hindi|arabic|french|spanish|german|russian|bengali|tamil|telugu)\b/i', $q, $m)) {
            return ucfirst(strtolower($m[1]));
        }

        if (preg_match('/\p{Devanagari}/u', $q)) {
            return 'Hindi';
        }
        if (preg_match('/\p{Arabic}/u', $q)) {
            return 'Arabic';
        }
        if (preg_match('/\p{Bengali}/u', $q)) {
            return 'Bengali';
        }
        if (preg_match('/\p{Tamil}/u', $q)) {
            return 'Tamil';
        }
        if (preg_match('/\p{Telugu}/u', $q)) {
            return 'Telugu';
        }
        if (preg_match('/\p{Cyrillic}/u', $q)) {
            return 'Russian';
        }
        if (preg_match('/\p{Han}/u', $q)) {
            return 'Chinese';
        }

        // Check common European Latin-script stopwords before defaulting Latin queries to English
        $lower = ' ' . mb_strtolower($q) . ' ';
        if (preg_match('/\b(hola|gracias|cómo|como\s+puedo|qué|precio|ayuda|necesito|información)\b/u', $lower)) {
            return 'Spanish';
        }
        if (preg_match('/\b(bonjour|merci|comment|combien|besoin|aide|quels\s+sont)\b/u', $lower)) {
            return 'French';
        }
        if (preg_match('/\b(hallo|danke|wie\s+kann|bitte|preis|hilfe)\b/u', $lower)) {
            return 'German';
        }

        return 'English';
    }

    /**
     * Resolves the current organization settings from the active request context.
     */
    private function getSettings(): OrganizationSetting
    {
        if (auth()->check()) {
            $user = auth()->user();
            if ($user && $user->organization) {
                return $user->organization->settings ?? OrganizationSetting::firstOrCreate([
                    'organization_id' => $user->organization_id,
                ]);
            }
        }

        $sanctumUser = request()->user('sanctum');
        if ($sanctumUser && $sanctumUser->organization) {
            return $sanctumUser->organization->settings ?? OrganizationSetting::firstOrCreate([
                'organization_id' => $sanctumUser->organization_id,
            ]);
        }

        $widgetKey = request()->input('widget_key') ?? request()->header('X-Widget-Key');
        if ($widgetKey) {
            $setting = OrganizationSetting::where('public_widget_key', $widgetKey)->first();
            if ($setting) {
                return $setting;
            }
        }

        $subdomain = request()->input('subdomain');
        if ($subdomain) {
            $org = Organization::where('name', 'like', "%{$subdomain}%")->first();
            if ($org) {
                return $org->settings ?? OrganizationSetting::firstOrCreate([
                    'organization_id' => $org->id,
                ]);
            }
        }

        $firstOrg = Organization::first();
        if ($firstOrg) {
            return $firstOrg->settings ?? OrganizationSetting::firstOrCreate([
                'organization_id' => $firstOrg->id,
            ]);
        }

        return new OrganizationSetting([
            'gemini_model' => 'gemini-2.5-flash',
            'restriction_template' => 'strict_retrieval',
            'strict_context_enforcement' => true,
        ]);
    }

    /**
     * Generates a base system prompt matching the selected template.
     */
    private function getSystemPromptFromTemplate(OrganizationSetting $settings): string
    {
        $assistantName = $settings->assistant_name ?: ($settings->organization?->name ? ($settings->organization->name . ' Assistant') : 'Support Assistant');

        if (!empty(trim($settings->custom_system_prompt ?? ''))) {
            return trim($settings->custom_system_prompt);
        }

        switch ($settings->restriction_template) {
            case 'hr_policy':
                return "You are an HR Assistant named {$assistantName}. Answer questions regarding employee benefits, leaves, and policies using the provided context. Keep it direct and professional.";

            case 'general_faq':
                return "You are a helpful customer FAQ assistant named {$assistantName}. Use the provided context to answer questions about our services and guidelines.";

            case 'custom':
                return "You are {$assistantName}, a helpful organizational assistant.";

            case 'strict_retrieval':
            default:
                return "You are {$assistantName}, representing the organization. Answer the user's question strictly using the provided Knowledge Base and Organization Context. Do not invent facts outside the provided context.";
        }
    }

    private function cleanExcerpt(string $excerpt): string
    {
        $excerpt = trim(preg_replace('/\s+/', ' ', $excerpt) ?? $excerpt);
        return $excerpt !== '' ? (rtrim($excerpt, '.') . '.') : '';
    }

    private function generateOfflineAnswerFromMetadata(string $question, string $orgDetails, OrganizationSetting $settings, array $slicedContext = []): string
    {
        $lower = strtolower(trim($question));
        $assistantName = $settings->assistant_name ?: 'Assistant';
        $org = $settings->organization;
        $orgName = $org?->name ?: 'our organization';
        $whatsappUrl = $settings->getWhatsAppDirectUrl();
        $waNumber = $settings->whatsapp_number ?: $settings->whatsapp_sender_phone;

        // 1. Live human / team connection request
        if (preg_match('/\b(connect(\s+with|\s+to)?\s+(the\s+)?team|talk\s+to|speak\s+with|human\s+agent|live\s+agent|support\s+team|connect\s+to\s+agent)\b/i', $lower)) {
            $response = "I would be glad to connect you with our **{$orgName}** support team! Could you please share your **Name** and the **Reason** for your enquiry?";
            if ($whatsappUrl) {
                $response .= "\n\nYou can also message us directly on [WhatsApp]({$whatsappUrl})" . ($waNumber ? " at {$waNumber}" : '') . '.';
            }
            return $response;
        }

        // 2. Standalone Greetings ONLY
        if (preg_match('/^(hi|hello|hey|greetings|good\s+(morning|afternoon|evening)|hola)[\s!?.]*$/i', $lower)) {
            if (!empty($settings->welcome_message) && $this->detectQueryLanguage($settings->welcome_message) === $this->detectQueryLanguage($question)) {
                return $settings->welcome_message;
            }
            return "Hello! Welcome to **{$orgName}**. I am {$assistantName}, your virtual assistant. How may I assist you today?";
        }

        // 3. ALWAYS prioritize retrieved RAG Knowledge Base chunks first!
        if (!empty($slicedContext)) {
            $relevantSnippets = [];
            foreach (array_slice($slicedContext, 0, 2) as $idx => $item) {
                $rawText = $item['chunk']->chunk_text ?? ($item['excerpt'] ?? '');
                $clean = $this->cleanRawMetadataHeaders((string) $rawText, $orgName);
                if (mb_strlen($clean) > 20 && !str_contains($clean, 'Never reveal passwords')) {
                    $label = '[' . ($idx + 1) . ']';
                    $relevantSnippets[] = mb_substr($clean, 0, 600) . " {$label}";
                }
            }

            if (!empty($relevantSnippets)) {
                return "Based on **{$orgName}**'s knowledge base:\n\n" . implode("\n\n", $relevantSnippets);
            }
        }

        // 4. Contact / WhatsApp inquiry
        if (preg_match('/\b(contact|whatsapp|phone|reach|call|email)\b/i', $lower)) {
            if ($whatsappUrl) {
                return "You can reach the **{$orgName}** team directly on WhatsApp" . ($waNumber ? " ({$waNumber})" : '') . ":\n\n"
                    . "[Connect on WhatsApp]({$whatsappUrl})\n\n"
                    . "Or ask to connect with a live support agent right here in this chat.";
            }
            return "You can reach the **{$orgName}** team directly by asking to connect with a live support agent right here in this chat.";
        }

        // 5. Organization description fallback if configured
        if (!empty($orgDetails)) {
            $cleanOrg = $this->cleanRawMetadataHeaders($orgDetails, $orgName);
            if (mb_strlen($cleanOrg) > 20) {
                return mb_substr($cleanOrg, 0, 500) . "\n\nWould you like me to connect you with a support agent for more details?";
            }
        }

        return "Welcome to **{$orgName}**. I could not find a specific match for that question in our indexed knowledge base yet. Please try rephrasing your question or ask to connect with a live support agent.";
    }

    private function cleanRawMetadataHeaders(string $rawText, string $orgName): string
    {
        $text = $rawText;
        $text = preg_replace('/You are the official AI assistant for [^.]+\./i', '', $text);
        $text = preg_replace('/^Organization Name:\s*.*$/im', '', $text);
        $text = preg_replace('/^Website:\s*.*$/im', '', $text);
        $text = preg_replace('/^Industry:\s*.*$/im', '', $text);
        $text = preg_replace('/^Target Audience:\s*.*$/im', '', $text);
        $text = preg_replace('/^Primary Objective:\s*.*$/im', '', $text);
        $text = preg_replace('/^Communication Languages:\s*.*$/im', '', $text);
        $text = preg_replace('/^Official Information Source:\s*.*$/im', '', $text);
        $text = preg_replace('/^Contact Channel:\s*.*$/im', '', $text);
        $text = preg_replace('/^Organization Description:\s*/im', '', $text);
        $text = preg_replace('/^(ANSWERING|PATIENT SUPPORT|HUMAN HANDOFF|HUMAN HANDOFF & AGENT ESCALATION|MEDICAL QUESTIONS|PRIVACY|STYLE):\s*/im', '', $text);
        $text = preg_replace('/^Step \d+:\s*.*$/im', '', $text);
        $text = preg_replace('/^Whenever a visitor asks to speak with.*$/im', '', $text);
        $text = preg_replace('/^Our system provides two options:.*$/im', '', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", trim((string) $text));

        return (string) $text;
    }
}
