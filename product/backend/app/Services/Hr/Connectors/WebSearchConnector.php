<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Official Web Search Sourcing Connector (SerpAPI, Google Custom Search, Tavily, Brave).
 * Runs X-ray talent queries across public profiles without scraping or violating anti-bot rules.
 */
class WebSearchConnector implements RecruitmentConnectorInterface
{
    public function key(): string
    {
        return 'web_search';
    }

    public function displayName(): string
    {
        return 'Web Search Talent Sourcing (Google / SerpAPI / Tavily)';
    }

    public function providerType(): string
    {
        return 'web_search';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function capabilities(): array
    {
        return ['search', 'xray_web_search', 'multi_engine'];
    }

    public function testConnection(HrSourceConnection $connection): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $engine = (string) ($config['engine'] ?? 'serpapi');
        $apiKey = $this->decryptValue($config['api_key_encrypted'] ?? null);

        if (! $apiKey) {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'message' => 'Web Search requires an API Key (SerpAPI, Google Custom Search, Tavily, or Brave).',
            ];
        }

        if ($engine === 'google_cse' && empty($config['cse_id'])) {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'message' => 'Google Custom Search requires a Search Engine ID (cx / cse_id).',
            ];
        }

        return [
            'ok' => true,
            'status' => HrSourceConnection::STATUS_ACTIVE,
            'message' => "Web Search ({$engine}) credentials configured and ready.",
        ];
    }

    public function search(HrSourceConnection $connection, HrHiringRequirement $requirement, Collection $skills): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $engine = (string) ($config['engine'] ?? 'serpapi');
        $apiKey = $this->decryptValue($config['api_key_encrypted'] ?? null);
        if (! $apiKey) {
            return [];
        }

        $domains = array_filter(array_map('trim', explode(',', (string) ($config['target_domains'] ?? 'linkedin.com/in, github.com'))));
        $siteQuery = count($domains) > 0
            ? '(' . implode(' OR ', array_map(fn (string $d): string => "site:{$d}", $domains)) . ')'
            : '';

        $topSkills = $skills->take(3)->pluck('skill_name')->map(fn (string $s): string => "\"{$s}\"")->implode(' ');
        $location = $requirement->location ? "\"{$requirement->location}\"" : '';
        $query = trim("{$siteQuery} \"{$requirement->title}\" {$topSkills} {$location}");
        $limit = max(1, min(20, (int) ($config['max_results'] ?? 10)));

        $rawItems = match ($engine) {
            'google_cse' => $this->queryGoogleCse($apiKey, (string) ($config['cse_id'] ?? ''), $query, $limit),
            'tavily' => $this->queryTavily($apiKey, $query, $limit),
            'brave' => $this->queryBrave($apiKey, $query, $limit),
            default => $this->querySerpApi($apiKey, $query, $limit),
        };

        $skillList = $skills->pluck('skill_name')->values()->all();

        return array_values(array_map(function (array $item) use ($connection, $skillList): array {
            $url = (string) ($item['url'] ?? '');
            $title = (string) ($item['title'] ?? 'Web Candidate');
            $snippet = (string) ($item['snippet'] ?? '');
            $name = trim(preg_replace('/\s*[-|–].*$/', '', $title) ?: $title);

            $matchedSkills = array_values(array_filter(
                $skillList,
                fn (string $sk): bool => stripos($title.' '.$snippet, $sk) !== false
            ));

            preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $snippet, $emailMatch);

            return [
                'external_ref' => 'web:'.md5($url ?: $title),
                'candidate_name' => mb_substr($name, 0, 120),
                'candidate_email' => $emailMatch[0] ?? null,
                'candidate_phone' => null,
                'current_title' => mb_substr($title, 0, 160),
                'current_company' => null,
                'location' => null,
                'experience_years' => null,
                'skills' => $matchedSkills,
                'profile_url' => $url ?: null,
                'profile_summary' => mb_substr($snippet, 0, 500),
                'source_label' => $connection->display_name,
                'is_demo_record' => false,
            ];
        }, $rawItems));
    }

    /**
     * @return array<int, array{title: string, url: string, snippet: string}>
     */
    private function querySerpApi(string $apiKey, string $query, int $limit): array
    {
        try {
            $res = Http::timeout(12)->get('https://serpapi.com/search.json', [
                'engine' => 'google',
                'q' => $query,
                'num' => $limit,
                'api_key' => $apiKey,
            ]);
            if (! $res->successful()) {
                return [];
            }

            return array_map(fn (array $r): array => [
                'title' => (string) ($r['title'] ?? ''),
                'url' => (string) ($r['link'] ?? ''),
                'snippet' => (string) ($r['snippet'] ?? ''),
            ], $res->json('organic_results', []));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array{title: string, url: string, snippet: string}>
     */
    private function queryGoogleCse(string $apiKey, string $cseId, string $query, int $limit): array
    {
        if ($cseId === '') {
            return [];
        }
        try {
            $res = Http::timeout(12)->get('https://www.googleapis.com/customsearch/v1', [
                'key' => $apiKey,
                'cx' => $cseId,
                'q' => $query,
                'num' => min(10, $limit),
            ]);
            if (! $res->successful()) {
                return [];
            }

            return array_map(fn (array $r): array => [
                'title' => (string) ($r['title'] ?? ''),
                'url' => (string) ($r['link'] ?? ''),
                'snippet' => (string) ($r['snippet'] ?? ''),
            ], $res->json('items', []));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array{title: string, url: string, snippet: string}>
     */
    private function queryTavily(string $apiKey, string $query, int $limit): array
    {
        try {
            $res = Http::timeout(12)->post('https://api.tavily.com/search', [
                'api_key' => $apiKey,
                'query' => $query,
                'max_results' => $limit,
            ]);
            if (! $res->successful()) {
                return [];
            }

            return array_map(fn (array $r): array => [
                'title' => (string) ($r['title'] ?? ''),
                'url' => (string) ($r['url'] ?? ''),
                'snippet' => (string) ($r['content'] ?? ''),
            ], $res->json('results', []));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array{title: string, url: string, snippet: string}>
     */
    private function queryBrave(string $apiKey, string $query, int $limit): array
    {
        try {
            $res = Http::timeout(12)
                ->withHeaders(['X-Subscription-Token' => $apiKey, 'Accept' => 'application/json'])
                ->get('https://api.search.brave.com/res/v1/web/search', [
                    'q' => $query,
                    'count' => $limit,
                ]);
            if (! $res->successful()) {
                return [];
            }

            return array_map(fn (array $r): array => [
                'title' => (string) ($r['title'] ?? ''),
                'url' => (string) ($r['url'] ?? ''),
                'snippet' => (string) ($r['description'] ?? ''),
            ], $res->json('web.results', []));
        } catch (\Throwable) {
            return [];
        }
    }

    private function decryptValue(?string $encrypted): ?string
    {
        if (! $encrypted) {
            return null;
        }
        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return $encrypted;
        }
    }
}
