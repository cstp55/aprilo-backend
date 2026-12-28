<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class LinkedInPluginConnector implements RecruitmentConnectorInterface
{
    public function key(): string
    {
        return 'linkedin_recruiter';
    }

    public function displayName(): string
    {
        return 'LinkedIn Recruiter / Plugin Connector';
    }

    public function providerType(): string
    {
        return 'job_board';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function capabilities(): array
    {
        return ['search', 'plugin_api', 'oauth_or_token', 'webhook_ingest'];
    }

    public function testConnection(HrSourceConnection $connection): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $endpoint = trim((string) ($config['test_endpoint_url'] ?? $config['plugin_endpoint_url'] ?? ''));
        $token = $this->decryptValue($config['access_token_encrypted'] ?? $config['api_key_encrypted'] ?? null);

        if ($endpoint === '' || ! $token) {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'message' => 'LinkedIn requires a Plugin/API Endpoint URL and Access Token or API Key before activation.',
            ];
        }

        try {
            $header = (string) ($config['auth_header'] ?? 'Authorization');
            $prefix = (string) ($config['auth_prefix'] ?? 'Bearer');
            $headerVal = $prefix !== '' ? trim("{$prefix} {$token}") : $token;

            $res = Http::timeout(8)
                ->withHeaders([$header => $headerVal, 'Accept' => 'application/json'])
                ->get($endpoint);

            if ($res->successful() || $res->status() === 405) {
                return [
                    'ok' => true,
                    'status' => HrSourceConnection::STATUS_ACTIVE,
                    'message' => 'LinkedIn plugin endpoint verified and active.',
                ];
            }

            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_ERROR,
                'message' => "LinkedIn plugin returned HTTP {$res->status()}.",
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_ERROR,
                'message' => 'LinkedIn connection failed: '.$e->getMessage(),
            ];
        }
    }

    public function search(HrSourceConnection $connection, HrHiringRequirement $requirement, Collection $skills): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $endpoint = trim((string) ($config['plugin_endpoint_url'] ?? ''));
        $token = $this->decryptValue($config['access_token_encrypted'] ?? $config['api_key_encrypted'] ?? null);

        if ($endpoint === '' || ! $token) {
            return [];
        }

        $header = (string) ($config['auth_header'] ?? 'Authorization');
        $prefix = (string) ($config['auth_prefix'] ?? 'Bearer');
        $headerVal = $prefix !== '' ? trim("{$prefix} {$token}") : $token;

        try {
            $res = Http::timeout(12)
                ->withHeaders([$header => $headerVal, 'Accept' => 'application/json'])
                ->post($endpoint, [
                    'title' => $requirement->title,
                    'location' => $requirement->location,
                    'min_experience_years' => $requirement->min_experience_years,
                    'skills' => $skills->pluck('skill_name')->values()->all(),
                    'recruiter_org_urn' => $config['recruiter_org_urn'] ?? null,
                ]);

            if (! $res->successful()) {
                return [];
            }

            $items = $res->json('candidates') ?? $res->json('data') ?? $res->json('elements') ?? [];
            if (! is_array($items)) {
                return [];
            }

            return array_values(array_map(fn (array $row): array => [
                'external_ref' => 'linkedin:'.($row['id'] ?? $row['profile_url'] ?? md5(json_encode($row))),
                'candidate_name' => (string) ($row['name'] ?? $row['full_name'] ?? 'LinkedIn Candidate'),
                'candidate_email' => $row['email'] ?? null,
                'candidate_phone' => $row['phone'] ?? null,
                'current_title' => $row['headline'] ?? $row['title'] ?? null,
                'current_company' => $row['company'] ?? $row['current_company'] ?? null,
                'location' => $row['location'] ?? null,
                'experience_years' => isset($row['experience_years']) ? (float) $row['experience_years'] : null,
                'skills' => is_array($row['skills'] ?? null) ? $row['skills'] : [],
                'profile_url' => $row['profile_url'] ?? $row['linkedin_url'] ?? null,
                'profile_summary' => $row['summary'] ?? $row['headline'] ?? null,
                'source_label' => $connection->display_name,
                'is_demo_record' => false,
            ], array_filter($items, 'is_array')));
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
