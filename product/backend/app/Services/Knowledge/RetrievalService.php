<?php

namespace App\Services\Knowledge;

use App\Jobs\ProcessKnowledgeSource;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Services\AI\EmbeddingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RetrievalService
{
    public function __construct(
        private readonly SourceAccessService $access,
        private readonly EmbeddingService $embeddings
    ) {
    }

    /**
     * Auto-index any uploaded knowledge sources that were queued when no background queue worker was running,
     * and backfill missing chunk embeddings if needed.
     */
    public function ensurePendingSourcesIndexed(string $organizationId): void
    {
        if ($organizationId === '') {
            return;
        }

        try {
            $pendingSources = KnowledgeSource::query()
                ->where('organization_id', $organizationId)
                ->where('status', 'uploaded')
                ->limit(3)
                ->get();

            foreach ($pendingSources as $pending) {
                ProcessKnowledgeSource::dispatchSync($pending->id);
            }
        } catch (\Throwable $e) {
            Log::warning('Auto-indexing pending knowledge sources failed: ' . $e->getMessage());
        }
    }

    /**
     * Authenticated user-scoped hybrid Vector + Lexical RAG retrieval.
     */
    public function retrieve(User $user, string $question, int $limit = 5): array
    {
        return $this->retrieveInternal(
            organizationId: (string) $user->organization_id,
            question: $question,
            limit: $limit,
            user: $user,
            excludeHrOnly: false
        );
    }

    /**
     * Public widget / organization-scoped hybrid Vector + Lexical RAG retrieval.
     */
    public function retrieveForOrganization(string $organizationId, string $question, int $limit = 5, bool $excludeHrOnly = true): array
    {
        return $this->retrieveInternal(
            organizationId: $organizationId,
            question: $question,
            limit: $limit,
            user: null,
            excludeHrOnly: $excludeHrOnly
        );
    }

    private function retrieveInternal(
        string $organizationId,
        string $question,
        int $limit,
        ?User $user = null,
        bool $excludeHrOnly = false
    ): array {
        $this->ensurePendingSourcesIndexed($organizationId);

        $terms = $this->terms($question);

        // 1. Generate query embedding scoped to this organization's API credentials
        $queryEmbedding = [];
        try {
            $queryEmbedding = $this->embeddings->embed($question, $organizationId);
        } catch (\Throwable $e) {
            Log::warning('Failed to generate embedding for retrieval: ' . $e->getMessage());
        }

        $driver = DB::getDriverName();
        $chunks = collect();

        if ($driver === 'pgsql' && !empty($queryEmbedding)) {
            $embeddingString = '[' . implode(',', $queryEmbedding) . ']';

            try {
                $chunks = KnowledgeChunk::query()
                    ->with('source')
                    ->where('organization_id', $organizationId)
                    ->whereHas('source', function ($query) use ($excludeHrOnly) {
                        $query->where('status', 'indexed');
                        if ($excludeHrOnly) {
                            $query->where('access_scope', '!=', 'hr_only');
                        }
                    })
                    ->selectRaw('*, (embedding <=> ?::vector) as distance', [$embeddingString])
                    ->orderByRaw('embedding <=> ?::vector', [$embeddingString])
                    ->limit(50)
                    ->get();
            } catch (\Throwable $e) {
                Log::error('pgvector search failed, falling back to database retrieval: ' . $e->getMessage());
            }
        }

        if ($chunks->isEmpty()) {
            $chunks = KnowledgeChunk::query()
                ->with('source')
                ->where('organization_id', $organizationId)
                ->whereHas('source', function ($query) use ($excludeHrOnly) {
                    $query->where('status', 'indexed');
                    if ($excludeHrOnly) {
                        $query->where('access_scope', '!=', 'hr_only');
                    }
                })
                ->latest('created_at')
                ->limit(300)
                ->get();
        }

        $ranked = [];
        $backfillBudget = 5; // On-the-fly embedding backfill budget for legacy chunks missing vectors

        foreach ($chunks as $chunk) {
            if (!$chunk->source) {
                continue;
            }
            if ($user !== null && !$this->access->canAccess($user, $chunk->source)) {
                continue;
            }

            // Backfill missing chunk embedding if query embedding succeeded
            $chunkEmbedding = $chunk->embedding;
            if (!empty($queryEmbedding) && empty($chunkEmbedding) && $backfillBudget > 0) {
                $backfillBudget--;
                try {
                    $generated = $this->embeddings->embed($chunk->chunk_text, $organizationId);
                    if (!empty($generated)) {
                        $chunk->update(['embedding' => $generated]);
                        $chunkEmbedding = $generated;
                    }
                } catch (\Throwable $e) {
                    // Continue with lexical score
                }
            }

            $keywordScore = $this->score($terms, $question, $chunk->chunk_text, $chunk->source->title);

            $vectorSimilarity = 0.0;
            if (isset($chunk->distance)) {
                $vectorSimilarity = 1.0 - (float) $chunk->distance;
            } elseif (!empty($queryEmbedding) && is_array($chunkEmbedding) && !empty($chunkEmbedding)) {
                $vectorSimilarity = $this->cosineSimilarity($queryEmbedding, $chunkEmbedding);
            }

            $normalizedKeyword = min($keywordScore / 10.0, 1.0);
            $normalizedVector = max(0.0, $vectorSimilarity);

            // If embeddings are available, weight 70% semantic vector + 30% keyword; otherwise pure lexical
            if (!empty($queryEmbedding) && !empty($chunkEmbedding)) {
                $hybridScore = ($normalizedVector * 0.7) + ($normalizedKeyword * 0.3);
                $minThreshold = 0.20;
            } else {
                $hybridScore = $normalizedKeyword;
                $minThreshold = 0.05;
            }

            if ($hybridScore < $minThreshold && $keywordScore <= 0) {
                continue;
            }

            $ranked[] = [
                'chunk' => $chunk,
                'source' => $chunk->source,
                'score' => round($hybridScore, 4),
                'semantic_score' => round($vectorSimilarity, 4),
                'lexical_score' => round($keywordScore, 4),
                'excerpt' => $this->excerpt($chunk->chunk_text, $terms),
                'matched_terms' => $this->matchedTerms($terms, $chunk->chunk_text . ' ' . $chunk->source->title),
            ];
        }

        // If strict threshold filtered everything out on a broad overview question ("tell me about your services"),
        // include top indexed chunks of the organization so RAG still grounds Gemini in the tenant's uploaded docs
        if (empty($ranked) && $chunks->isNotEmpty()) {
            foreach ($chunks->take(min($limit, 3)) as $chunk) {
                if (!$chunk->source || ($user !== null && !$this->access->canAccess($user, $chunk->source))) {
                    continue;
                }
                $ranked[] = [
                    'chunk' => $chunk,
                    'source' => $chunk->source,
                    'score' => 0.15,
                    'semantic_score' => 0.15,
                    'lexical_score' => 0.0,
                    'excerpt' => mb_substr($chunk->chunk_text, 0, 800),
                    'matched_terms' => [],
                ];
            }
        }

        usort($ranked, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return array_slice($ranked, 0, $limit);
    }

    private function cosineSimilarity(array $vec1, array $vec2): float
    {
        $dotProduct = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $count = count($vec1);

        if ($count === 0 || count($vec2) !== $count) {
            return 0.0;
        }

        for ($i = 0; $i < $count; $i++) {
            $dotProduct += (float) $vec1[$i] * (float) $vec2[$i];
            $normA += (float) $vec1[$i] * (float) $vec1[$i];
            $normB += (float) $vec2[$i] * (float) $vec2[$i];
        }

        if ($normA == 0.0 || $normB == 0.0) {
            return 0.0;
        }

        return $dotProduct / (sqrt($normA) * sqrt($normB));
    }

    private function score(array $terms, string $question, string $chunkText, string $sourceTitle): float
    {
        $haystack = mb_strtolower($chunkText);
        $title = mb_strtolower($sourceTitle);
        $score = 0.0;

        foreach ($terms as $term) {
            $count = substr_count($haystack, $term);

            if ($count > 0) {
                $score += 1 + min($count, 5) * 0.35;
            }

            if (str_contains($title, $term)) {
                $score += 0.6;
            }
        }

        $normalizedQuestion = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $question) ?? $question));

        if ($normalizedQuestion !== '' && str_contains($haystack, $normalizedQuestion)) {
            $score += 4;
        }

        return round($score, 4);
    }

    private function excerpt(string $text, array $terms, int $length = 800): string
    {
        $lower = mb_strtolower($text);
        $position = null;

        foreach ($terms as $term) {
            $found = mb_strpos($lower, $term);

            if ($found !== false) {
                $position = $position === null ? $found : min($position, $found);
            }
        }

        $start = max(0, ($position ?? 0) - 100);
        $excerpt = trim(mb_substr($text, $start, $length));

        if ($start > 0) {
            $excerpt = '...' . $excerpt;
        }

        if ($start + $length < mb_strlen($text)) {
            $excerpt .= '...';
        }

        return $excerpt;
    }

    private function matchedTerms(array $terms, string $text): array
    {
        $text = mb_strtolower($text);

        return array_values(array_filter($terms, fn (string $term) => str_contains($text, $term)));
    }

    private function terms(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];
        $stopwords = [
            'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'do', 'does', 'for', 'from',
            'how', 'i', 'in', 'is', 'it', 'may', 'of', 'on', 'or', 'our', 'please', 'policy',
            'should', 'the', 'their', 'to', 'we', 'what', 'when', 'where', 'who', 'with',
        ];

        $terms = array_filter($words, fn (string $word) => mb_strlen($word) >= 2 && !in_array($word, $stopwords, true));

        return array_values(array_unique($terms));
    }
}
