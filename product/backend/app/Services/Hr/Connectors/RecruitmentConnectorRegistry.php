<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrSourceConnection;
use App\Models\Organization;
use Illuminate\Support\Collection;

class RecruitmentConnectorRegistry
{
    /** @var array<string, RecruitmentConnectorInterface> */
    private array $connectors = [];

    public function __construct(
        InternalCandidatePoolConnector $internalPool,
        DemoTalentConnector $demoTalentPool
    ) {
        $this->register($internalPool);
        $this->register($demoTalentPool);
    }

    public function register(RecruitmentConnectorInterface $connector): void
    {
        $this->connectors[$connector->key()] = $connector;
    }

    public function resolve(string $providerKey): ?RecruitmentConnectorInterface
    {
        return $this->connectors[$providerKey] ?? null;
    }

    /**
     * Ensure every tenant has honest default source connections.
     * External job boards (LinkedIn, Naukri, Indeed) are explicitly registered
     * as `not_configured` until real OAuth/API credentials are provided.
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
                'display_name' => 'LinkedIn Recruiter API',
                'provider_type' => 'job_board',
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'is_demo' => false,
                'capabilities' => ['oauth_required', 'partner_api_only'],
            ],
            [
                'provider_key' => 'naukri_rms',
                'display_name' => 'Naukri RMS Connector',
                'provider_type' => 'job_board',
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'is_demo' => false,
                'capabilities' => ['api_credentials_required', 'authorized_feed_only'],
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
     * Test a connection honestly without fabricating success for unconfigured providers.
     *
     * @return array{ok: bool, status: string, message: string}
     */
    public function testConnection(HrSourceConnection $connection): array
    {
        $connector = $this->resolve($connection->provider_key);

        if (! $connector) {
            $result = [
                'ok' => false,
                'status' => HrSourceConnection::STATUS_NOT_CONFIGURED,
                'message' => "External connector '{$connection->display_name}' requires verified partner API credentials before activation. No mock or scraping fallback is permitted.",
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
