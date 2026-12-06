<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use Illuminate\Support\Collection;

interface RecruitmentConnectorInterface
{
    public function key(): string;

    public function displayName(): string;

    public function providerType(): string;

    public function isDemo(): bool;

    /**
     * @return array<int, string>
     */
    public function capabilities(): array;

    /**
     * Verify whether this connection is operational.
     *
     * @return array{ok: bool, status: string, message: string}
     */
    public function testConnection(HrSourceConnection $connection): array;

    /**
     * Fetch normalized raw candidate profiles for a requirement.
     *
     * @param Collection<int, \App\Models\HrRequirementSkill> $skills
     * @return array<int, array<string, mixed>>
     */
    public function search(HrSourceConnection $connection, HrHiringRequirement $requirement, Collection $skills): array;
}
