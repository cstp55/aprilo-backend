<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Future-proof dynamic HTTP/Webhook Plugin Adapter.
 * Allows adding ANY future sourcing plugin (Indeed, Foundit, Wellfound, Instahyre,
 * Hirist, or custom Chrome extensions) purely via configuration — zero code changes required.
 */
class CustomHttpPluginConnector implements RecruitmentConnectorInterface
{
    public function key(): string
    {
        return 'custom_http_plugin';
    }

    public function displayName(): string
    {
        return 'Custom Sourcing Plugin';
    }

    public function providerType(): string
    {
        return 'custom_plugin';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function capabilities(): array
    {
        return ['search', 'custom_plugin', 'dynamic_field_mapping', 'webhook_ingest'];
    }

    public function testConnection(HrSourceConnection $connection): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $endpoint = trim((string) ($config['test_endpoint_url'] ?? $config['plugin_endpoint_url'] ?? ''));

        if ($endpoint === '') {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'message' => 'Plugin Endpoint URL is required before activating this custom plugin.',
            ];
        }

        try {
            $res = $this->buildClient($config)->get($endpoint);
            if ($res->successful() || $res->status() === 405) {
                return [
                    'ok' => true,
                    'status' => HrSourceConnection::STATUS_ACTIVE,
                    'message' => "Custom plugin '{$connection->display_name}' verified and active.",
                ];
            }

            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_ERROR,
                'message' => "Custom plugin returned HTTP {$res->status()}.",
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_ERROR,
                'message' => 'Custom plugin test failed: '.$e->getMessage(),
            ];
        }
    }

    public function search(HrSourceConnection $connection, HrHiringRequirement $requirement, Collection $skills): array
    {
        $config = is_array($connection->config) ? $connection->config : [];
        $endpoint = trim((string) ($config['plugin_endpoint_url'] ?? ''));
        if ($endpoint === '') {
            return [];
        }

        $method = strtoupper((string) ($config['http_method'] ?? 'POST'));
        $payload = [
            'title' => $requirement->title,
            'location' => $requirement->location,
            'min_experience_years' => $requirement->min_experience_years,
            'skills' => $skills->pluck('skill_name')->values()->all(),
        ];

        try {
            $client = $this->buildClient($config);
            $res = $method === 'GET' ? $client->get($endpoint, $payload) : $client->post($endpoint, $payload);
            if (! $res->successful()) {
                return [];
            }

            $itemsPath = (string) ($config['response_items_path'] ?? 'data');
            $items = $itemsPath !== '' ? Arr::get($res->json(), $itemsPath, []) : $res->json();
            if (! is_array($items)) {
                return [];
            }

            $map = is_array($config['field_map'] ?? null) ? $config['field_map'] : [];

            return array_values(array_map(function (array $row) use ($connection, $map): array {
                $get = fn (string $k, string $default) => Arr::get($row, (string) ($map[$k] ?? $default));
                $extId = $get('external_id', 'id') ?: md5(json_encode($row));
                $rawSkills = $get('skills', 'skills');

                return [
                    'external_ref' => "{$connection->provider_key}:{$extId}",
                    'candidate_name' => (string) ($get('name', 'name') ?: 'Plugin Candidate'),
                    'candidate_email' => $get('email', 'email'),
                    'candidate_phone' => $get('phone', 'phone'),
                    'current_title' => $get('title', 'title'),
                    'current_company' => $get('company', 'company'),
                    'location' => $get('location', 'location'),
                    'experience_years' => is_numeric($get('experience_years', 'experience_years'))
                        ? (float) $get('experience_years', 'experience_years')
                        : null,
                    'skills' => is_array($rawSkills) ? $rawSkills : (is_string($rawSkills) ? array_map('trim', explode(',', $rawSkills)) : []),
                    'profile_url' => $get('profile_url', 'profile_url'),
                    'profile_summary' => $get('summary', 'summary'),
                    'source_label' => $connection->display_name,
                    'is_demo_record' => false,
                ];
            }, array_filter($items, 'is_array')));
        } catch (\Throwable) {
            return [];
        }
    }

    private function buildClient(array $config)
    {
        $headers = ['Accept' => 'application/json'];
        $authType = (string) ($config['auth_type'] ?? 'bearer');
        $rawKey = $config['api_key_encrypted'] ?? null;
        $secret = null;
        if (is_string($rawKey) && $rawKey !== '') {
            try {
                $secret = Crypt::decryptString($rawKey);
            } catch (\Throwable) {
                $secret = $rawKey;
            }
        }

        if ($secret && $authType === 'bearer') {
            $headers['Authorization'] = "Bearer {$secret}";
        } elseif ($secret && $authType === 'api_key_header') {
            $headers[(string) ($config['auth_header'] ?? 'X-Api-Key')] = $secret;
        }

        return Http::timeout(12)->withHeaders($headers);
    }
}
