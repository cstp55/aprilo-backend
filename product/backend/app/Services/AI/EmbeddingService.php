<?php

namespace App\Services\AI;

class EmbeddingService
{
    public function __construct(private readonly AiProviderInterface $provider)
    {
    }

    public function embed(string $text, ?string $organizationId = null): array
    {
        if ($this->provider instanceof GeminiAiProvider) {
            return $this->provider->createEmbedding($text, $organizationId);
        }

        return $this->provider->createEmbedding($text);
    }
}
