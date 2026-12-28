<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class NaukriPluginConnector implements RecruitmentConnectorInterface
{
    public function key(): string
    {
        return 'naukri_rms';
    }

    public function displayName(): string
    {
        return 'Naukri.com RMS / Plugin Connector';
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
        return ['search', 'plugin_api', 'resdex_sync', 'webhook_ingest'];
    }

    public function testConnection(HrSourceConnection $connection): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $endpoint = trim((string) ($config['test_endpoint_url'] ?? $config['plugin_endpoint_url'] ?? ''));
        $apiKey = $this->decryptValue($config['api_key_encrypted'] ?? null);

        if ($endpoint === '' || ! $apiKey) {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'message' => 'Naukri.com requires a Plugin/RMS Endpoint URL and API Key / Partner Token before activation.',
            ];
        }

        try {
            $header = (string) ($config['auth_header'] ?? 'X-Api-Key');
            $res = Http::timeout(8)
                ->withHeaders([$header => $apiKey, 'Accept' => 'application/json'])
                ->get($endpoint);

            if ($res->successful() || $res->status() === 405) {
                return [
                    'ok' => true,
                    'status' => HrSourceConnection::STATUS_ACTIVE,
                    'message' => 'Naukri.com plugin endpoint verified and active.',
                ];
            }

            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_ERROR,
                'message' => "Naukri.com plugin returned HTTP {$res->status()}.",
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_ERROR,
                'message' => 'Naukri.com connection failed: '.$e->getMessage(),
            ];
        }
    }

    public function search(HrSourceConnection $connection, HrHiringRequirement $requirement, Collection $skills): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $endpoint = trim((string) ($config['plugin_endpoint_url'] ?? ''));
        $apiKey = $this->decryptValue($config['api_key_encrypted'] ?? null);

        if ($endpoint === '' || ! $apiKey) {
            return [];
        }

        $header = (string) ($config['auth_header'] ?? 'X-Api-Key');

        try {
            $res = Http::timeout(12)
                ->withHeaders([$header => $apiKey, 'Accept' => 'application/json'])
                ->post($endpoint, [
                    'keywords' => $skills->pluck('skill_name')->values()->all(),
                    'role' => $requirement->title,
                    'location' => $requirement->location,
                    'min_exp' => $requirement->min_experience_years,
                    'max_exp' => $requirement->max_experience_years,
                    'recruiter_id' => $config['recruiter_id'] ?? null,
                    'account_id' => $config['account_id'] ?? null,
                ]);

            if (! $res->successful()) {
                return [];
            }

            $items = $res->json('candidates') ?? $res->json('profiles') ?? $res->json('data') ?? [];
            if (! is_array($items)) {
                return [];
            }

            return array_values(array_map(fn (array $row): array => [
                'external_ref' => 'naukri:'.($row['candidate_id'] ?? $row['id'] ?? md5(json_encode($row))),
                'candidate_name' => (string) ($row['name'] ?? $row['candidate_name'] ?? 'Naukri Candidate'),
                'candidate_email' => $row['email'] ?? null,
                'candidate_phone' => $row['mobile'] ?? $row['phone'] ?? null,
                'current_title' => $row['designation'] ?? $row['current_title'] ?? null,
                'current_company' => $row['company'] ?? $row['current_company'] ?? null,
                'location' => $row['location'] ?? $row['city'] ?? null,
                'experience_years' => isset($row['experience_years']) ? (float) $row['experience_years'] : null,
                'notice_period' => $row['notice_period'] ?? null,
                'expected_ctc' => isset($row['expected_ctc']) ? (int) $row['expected_ctc'] : null,
                'skills' => is_array($row['skills'] ?? null) ? $row['skills'] : [],
                'profile_url' => $row['profile_url'] ?? $row['naukri_url'] ?? null,
                'profile_summary' => $row['summary'] ?? $row['resume_headline'] ?? null,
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
