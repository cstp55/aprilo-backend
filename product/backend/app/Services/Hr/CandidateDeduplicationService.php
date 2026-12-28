<?php

namespace App\Services\Hr;

use App\Models\HrCandidate;
use App\Models\Organization;

/**
 * Zero-Duplicate Candidate Ingestion & Enrichment Service.
 * Guarantees that candidates arriving from LinkedIn, Naukri.com, Web Search,
 * or any future custom plugin NEVER create duplicate rows in `hr_candidates`.
 *
 * Matching order (strictly scoped to organization_id):
 *   1. normalized_email
 *   2. normalized_phone (exact or last 10 digits for E.164 consistency)
 *   3. normalized profile_url / linkedin_url inside parsed_profile
 *   4. external_ref (provider_key:id) inside parsed_profile
 */
class CandidateDeduplicationService
{
    public function normalizeEmail(?string $email): ?string
    {
        if (! $email) {
            return null;
        }
        $clean = mb_strtolower(trim($email));

        return filter_var($clean, FILTER_VALIDATE_EMAIL) ? $clean : null;
    }

    public function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (strlen($digits) < 7) {
            return null;
        }
        // Standardize to last 10 digits when >= 10 digits (e.g. +91-9876543210 -> 9876543210)
        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    public function normalizeProfileUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $clean = mb_strtolower(trim($url));
        $clean = preg_replace('#^https?://(www\.)?#', '', $clean) ?: $clean;
        $clean = strtok($clean, '?#') ?: $clean;
        $clean = rtrim($clean, '/');

        return $clean !== '' ? $clean : null;
    }

    /**
     * Upserts a candidate into `hr_candidates` without ever inserting a duplicate.
     *
     * @param  array<string, mixed>  $profile
     * @return array{candidate: HrCandidate, action: 'created'|'merged', matched_by: ?string}
     */
    public function upsert(Organization $org, array $profile, string $sourceKey): array
    {
        $email = $this->normalizeEmail($profile['email'] ?? $profile['candidate_email'] ?? null);
        $rawPhone = isset($profile['phone']) ? (string) $profile['phone'] : (isset($profile['candidate_phone']) ? (string) $profile['candidate_phone'] : null);
        $normPhone = $this->normalizePhone($rawPhone);
        $profileUrl = $this->normalizeProfileUrl($profile['profile_url'] ?? $profile['linkedin_url'] ?? null);
        $externalRef = ! empty($profile['external_ref']) ? trim((string) $profile['external_ref']) : null;

        $existing = null;
        $matchedBy = null;

        if ($email) {
            $existing = HrCandidate::query()
                ->where('organization_id', $org->id)
                ->where('normalized_email', $email)
                ->first();
            if ($existing) {
                $matchedBy = 'email';
            }
        }

        if (! $existing && $normPhone) {
            $existing = HrCandidate::query()
                ->where('organization_id', $org->id)
                ->where(function ($q) use ($normPhone): void {
                    $q->where('normalized_phone', $normPhone)
                        ->orWhere('normalized_phone', 'like', "%{$normPhone}");
                })
                ->first();
            if ($existing) {
                $matchedBy = 'phone';
            }
        }

        if (! $existing && ($profileUrl || $externalRef)) {
            $candidates = HrCandidate::query()
                ->where('organization_id', $org->id)
                ->whereNotNull('parsed_profile')
                ->get(['id', 'organization_id', 'name', 'email', 'normalized_email', 'phone', 'normalized_phone', 'location', 'current_company', 'experience_years', 'skills', 'parsed_profile', 'source']);

            foreach ($candidates as $cand) {
                $meta = is_array($cand->parsed_profile) ? $cand->parsed_profile : [];
                $storedUrls = array_filter([
                    $this->normalizeProfileUrl($meta['profile_url'] ?? null),
                    $this->normalizeProfileUrl($meta['linkedin_url'] ?? null),
                ]);
                if ($profileUrl && in_array($profileUrl, $storedUrls, true)) {
                    $existing = $cand;
                    $matchedBy = 'profile_url';
                    break;
                }
                $storedRefs = is_array($meta['external_refs'] ?? null) ? $meta['external_refs'] : [];
                if ($externalRef && in_array($externalRef, $storedRefs, true)) {
                    $existing = $cand;
                    $matchedBy = 'external_ref';
                    break;
                }
            }
        }

        $incomingSkills = is_array($profile['skills'] ?? null)
            ? array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $profile['skills']))))
            : [];

        if ($existing) {
            $mergedSkills = array_values(array_unique(array_merge(
                is_array($existing->skills) ? $existing->skills : [],
                $incomingSkills
            )));

            $meta = is_array($existing->parsed_profile) ? $existing->parsed_profile : [];
            $sources = is_array($meta['sources'] ?? null) ? $meta['sources'] : array_filter([$existing->source]);
            if (! in_array($sourceKey, $sources, true)) {
                $sources[] = $sourceKey;
            }
            $refs = is_array($meta['external_refs'] ?? null) ? $meta['external_refs'] : [];
            if ($externalRef && ! in_array($externalRef, $refs, true)) {
                $refs[] = $externalRef;
            }

            $meta['sources'] = array_values($sources);
            $meta['external_refs'] = array_values($refs);
            if ($profileUrl && empty($meta['profile_url'])) {
                $meta['profile_url'] = $profile['profile_url'] ?? $profile['linkedin_url'];
            }
            if (! empty($profile['current_title']) && empty($meta['current_title'])) {
                $meta['current_title'] = $profile['current_title'];
            }
            if (! empty($profile['profile_summary']) && empty($meta['profile_summary'])) {
                $meta['profile_summary'] = $profile['profile_summary'];
            }

            $existing->update([
                'email' => $existing->email ?: $email,
                'normalized_email' => $existing->normalized_email ?: $email,
                'phone' => $existing->phone ?: $rawPhone,
                'normalized_phone' => $existing->normalized_phone ?: $normPhone,
                'location' => $existing->location ?: ($profile['location'] ?? null),
                'current_company' => $existing->current_company ?: ($profile['current_company'] ?? null),
                'experience_years' => $existing->experience_years ?? (isset($profile['experience_years']) ? (float) $profile['experience_years'] : null),
                'skills' => $mergedSkills,
                'parsed_profile' => $meta,
            ]);

            return [
                'candidate' => $existing->fresh(),
                'action' => 'merged',
                'matched_by' => $matchedBy,
            ];
        }

        $candidate = HrCandidate::query()->create([
            'organization_id' => $org->id,
            'job_posting_id' => $profile['job_posting_id'] ?? null,
            'name' => trim((string) ($profile['name'] ?? $profile['candidate_name'] ?? 'Sourced Candidate')),
            'email' => $email,
            'normalized_email' => $email,
            'phone' => $rawPhone,
            'normalized_phone' => $normPhone,
            'location' => $profile['location'] ?? null,
            'current_company' => $profile['current_company'] ?? null,
            'experience_years' => isset($profile['experience_years']) ? (float) $profile['experience_years'] : null,
            'source' => $sourceKey,
            'skills' => $incomingSkills,
            'stage' => 'applied',
            'parsed_profile' => [
                'sources' => [$sourceKey],
                'external_refs' => $externalRef ? [$externalRef] : [],
                'profile_url' => $profile['profile_url'] ?? $profile['linkedin_url'] ?? null,
                'current_title' => $profile['current_title'] ?? null,
                'profile_summary' => $profile['profile_summary'] ?? null,
            ],
        ]);

        return [
            'candidate' => $candidate,
            'action' => 'created',
            'matched_by' => null,
        ];
    }

    /**
     * Batch-ingest multiple candidate profiles from a plugin or web search run.
     *
     * @param  array<int, array<string, mixed>>  $profiles
     * @return array{total: int, created: int, merged: int, results: array<int, array<string, mixed>>}
     */
    public function upsertBatch(Organization $org, array $profiles, string $sourceKey): array
    {
        $created = 0;
        $merged = 0;
        $results = [];

        foreach ($profiles as $profile) {
            if (! is_array($profile)) {
                continue;
            }
            $res = $this->upsert($org, $profile, $sourceKey);
            if ($res['action'] === 'created') {
                $created++;
            } else {
                $merged++;
            }
            $results[] = [
                'candidate_id' => $res['candidate']->id,
                'name' => $res['candidate']->name,
                'action' => $res['action'],
                'matched_by' => $res['matched_by'],
            ];
        }

        return [
            'total' => count($results),
            'created' => $created,
            'merged' => $merged,
            'results' => $results,
        ];
    }
}
