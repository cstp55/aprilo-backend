<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrCandidate;
use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use Illuminate\Support\Collection;

class InternalCandidatePoolConnector implements RecruitmentConnectorInterface
{
    public function key(): string
    {
        return 'internal_pool';
    }

    public function displayName(): string
    {
        return 'Internal Candidate Pool';
    }

    public function providerType(): string
    {
        return 'internal';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function capabilities(): array
    {
        return ['search', 'tenant_scoped', 'verified_internal_db'];
    }

    public function testConnection(HrSourceConnection $connection): array
    {
        $count = HrCandidate::query()
            ->where('organization_id', $connection->organization_id)
            ->count();

        return [
            'ok' => true,
            'status' => HrSourceConnection::STATUS_ACTIVE,
            'message' => "Connected to tenant candidate database ({$count} candidate profiles available).",
        ];
    }

    public function search(HrSourceConnection $connection, HrHiringRequirement $requirement, Collection $skills): array
    {
        $candidates = HrCandidate::query()
            ->where('organization_id', $connection->organization_id)
            ->latest()
            ->limit(100)
            ->get();

        return $candidates->map(function (HrCandidate $candidate): array {
            $parsed = is_array($candidate->parsed_resume_json) ? $candidate->parsed_resume_json : [];
            $skillList = $candidate->skills ?? ($parsed['skills'] ?? []);

            return [
                'candidate_id' => $candidate->id,
                'external_ref' => 'internal:' . $candidate->id,
                'candidate_name' => $candidate->name,
                'candidate_email' => $candidate->email,
                'candidate_phone' => $candidate->phone,
                'current_title' => $candidate->current_title ?: ($parsed['current_title'] ?? null),
                'current_company' => $candidate->current_company ?: ($parsed['current_company'] ?? null),
                'location' => $candidate->location ?: ($parsed['location'] ?? null),
                'experience_years' => $candidate->total_experience_years ?? ($parsed['experience_years'] ?? null),
                'notice_period' => $candidate->notice_period_days !== null ? ($candidate->notice_period_days . ' days') : null,
                'expected_ctc' => $candidate->expected_salary ? (int) $candidate->expected_salary : null,
                'skills' => is_array($skillList) ? array_values($skillList) : [],
                'source_label' => 'Internal Candidate Pool',
                'is_demo_record' => false,
                'profile_summary' => $parsed['summary'] ?? ($candidate->notes ?? 'Existing candidate in tenant talent pool.'),
            ];
        })->all();
    }
}
