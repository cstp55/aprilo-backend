<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrSourceConnection;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class RecruitmentConnectorRegistry
{
    /** @var array<string, RecruitmentConnectorInterface> */
    private array $connectors = [];

    private CustomHttpPluginConnector $customPluginConnector;

    public function __construct(
        InternalCandidatePoolConnector $internalPool,
        DemoTalentConnector $demoTalentPool,
        LinkedInPluginConnector $linkedInPlugin,
        NaukriPluginConnector $naukriPlugin,
        WebSearchConnector $webSearch,
        CustomHttpPluginConnector $customPluginConnector,
    ) {
        $this->customPluginConnector = $customPluginConnector;
        $this->register($internalPool);
        $this->register($demoTalentPool);
        $this->register($linkedInPlugin);
        $this->register($naukriPlugin);
        $this->register($webSearch);
    }

    public function register(RecruitmentConnectorInterface $connector): void
    {
        $this->connectors[$connector->key()] = $connector;
    }

    public function resolve(string $providerKey, ?HrSourceConnection $connection = null): ?RecruitmentConnectorInterface
    {
        if (isset($this->connectors[$providerKey])) {
            return $this->connectors[$providerKey];
        }

        if ($connection && $connection->provider_type === 'custom_plugin') {
            return $this->customPluginConnector;
        }

        return null;
    }

    /**
     * Ensure every tenant has default source connections (Internal, Demo, LinkedIn, Naukri, Web Search).
     *
     * @return Collection<int, HrSourceConnection>
     */
    public function ensureDefaultConnections(Organization $org): Collection
    {
        $defaults = [
            [
                'provider_key' => 'internal_pool',
                'display_name' => 'Internal Candidate Pool',
                'provider_type' => 'internal',
                'status' => HrSourceConnection::STATUS_ACTIVE,
                'is_demo' => false,
                'capabilities' => ['search', 'tenant_scoped', 'verified_internal_db'],
            ],
            [
                'provider_key' => 'demo_talent_pool',
                'display_name' => 'Aprilo Demo Talent Pool (Sandbox)',
                'provider_type' => 'demo',
                'status' => HrSourceConnection::STATUS_ACTIVE,
                'is_demo' => true,
                'capabilities' => ['search', 'deterministic_demo', 'sandbox_only'],
            ],
            [
                'provider_key' => 'linkedin_recruiter',
                'display_name' => 'LinkedIn Recruiter / Plugin',
                'provider_type' => 'job_board',
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'is_demo' => false,
                'capabilities' => ['search', 'plugin_api', 'webhook_ingest'],
            ],
            [
                'provider_key' => 'naukri_rms',
                'display_name' => 'Naukri.com RMS / Plugin',
                'provider_type' => 'job_board',
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'is_demo' => false,
                'capabilities' => ['search', 'plugin_api', 'webhook_ingest'],
            ],
            [
                'provider_key' => 'web_search',
                'display_name' => 'Web Search Sourcing (Google / SerpAPI / Tavily)',
                'provider_type' => 'web_search',
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'is_demo' => false,
                'capabilities' => ['search', 'xray_web_search', 'multi_engine'],
            ],
        ];

        foreach ($defaults as $def) {
            HrSourceConnection::query()->firstOrCreate(
                [
                    'organization_id' => $org->id,
                    'provider_key' => $def['provider_key'],
                ],
                $def
            );
        }

        return HrSourceConnection::query()
            ->where('organization_id', $org->id)
            ->orderByDesc('status')
            ->orderBy('display_name')
            ->get();
    }

    /**
     * Save encrypted plugin configuration for LinkedIn, Naukri, Web Search, or any Custom Plugin.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveConfig(HrSourceConnection $connection, array $input): HrSourceConnection
    {
        $config = is_array($connection->config) ? $connection->config : [];

        $plainKeys = [
            'plugin_endpoint_url',
            'test_endpoint_url',
            'auth_type',
            'auth_header',
            'auth_prefix',
            'http_method',
            'response_items_path',
            'client_id',
            'recruiter_org_urn',
            'recruiter_id',
            'account_id',
            'engine',
            'cse_id',
            'target_domains',
            'max_results',
            'field_map',
        ];

        foreach ($plainKeys as $k) {
            if (array_key_exists($k, $input) && $input[$k] !== null) {
                $config[$k] = $input[$k];
            }
        }

        $secretMap = [
            'api_key' => 'api_key_encrypted',
            'access_token' => 'access_token_encrypted',
            'client_secret' => 'client_secret_encrypted',
        ];

        foreach ($secretMap as $rawKey => $encKey) {
            if (! empty($input[$rawKey]) && is_string($input[$rawKey])) {
                $config[$encKey] = Crypt::encryptString($input[$rawKey]);
            }
        }

        if (empty($config['ingest_secret'])) {
            $config['ingest_secret'] = 'hrsrc_'.Str::lower(Str::random(24));
        }

        $connection->update([
            'display_name' => $input['display_name'] ?? $connection->display_name,
            'config' => $config,
            'status' => ($input['activate'] ?? false)
                ? HrSourceConnection::STATUS_ACTIVE
                : ($connection->status === HrSourceConnection::STATUS_NOT_CONFIGURED
                    ? HrSourceConnection::STATUS_ACTIVE
                    : $connection->status),
            'last_error' => null,
        ]);

        return $connection->fresh();
    }

    /**
     * Register a brand-new dynamic custom sourcing plugin for any future job board/ATS.
     *
     * @param  array<string, mixed>  $input
     */
    public function registerCustomPlugin(Organization $org, array $input, ?string $createdBy = null): HrSourceConnection
    {
        $slug = Str::slug((string) ($input['provider_key'] ?? $input['display_name'] ?? 'custom-plugin'), '_');
        $providerKey = str_starts_with($slug, 'plugin_') ? $slug : 'plugin_'.$slug;

        $connection = HrSourceConnection::query()->updateOrCreate(
            [
                'organization_id' => $org->id,
                'provider_key' => $providerKey,
            ],
            [
                'display_name' => (string) $input['display_name'],
                'provider_type' => 'custom_plugin',
                'status' => HrSourceConnection::STATUS_ACTIVE,
                'is_demo' => false,
                'capabilities' => ['search', 'custom_plugin', 'dynamic_field_mapping', 'webhook_ingest'],
                'created_by' => $createdBy,
            ]
        );

        return $this->saveConfig($connection, $input);
    }

    /**
     * Strip encrypted secrets before returning connection configs to API/UI.
     *
     * @return array<string, mixed>
     */
    public function sanitizeForClient(HrSourceConnection $connection): array
    {
        $arr = $connection->toArray();
        $cfg = is_array($connection->config) ? $connection->config : [];

        $arr['has_api_key'] = ! empty($cfg['api_key_encrypted']);
        $arr['has_access_token'] = ! empty($cfg['access_token_encrypted']);
        $arr['has_client_secret'] = ! empty($cfg['client_secret_encrypted']);

        unset($cfg['api_key_encrypted'], $cfg['access_token_encrypted'], $cfg['client_secret_encrypted']);
        $arr['config'] = $cfg;

        return $arr;
    }

    /**
     * Test a connection honestly without fabricating success for unconfigured providers.
     *
     * @return array{ok: bool, status: string, message: string}
     */
    public function testConnection(HrSourceConnection $connection): array
    {
        $connector = $this->resolve($connection->provider_key, $connection);

        if (! $connector) {
            $result = [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'message' => "External connector '{$connection->display_name}' requires verified partner API credentials before activation.",
            ];
        } else {
            $result = $connector->testConnection($connection);
        }

        $connection->update([
            'status' => $result['status'],
            'last_tested_at' => now(),
            'last_error' => $result['ok'] ? null : $result['message'],
        ]);

        return $result;
    }
}
