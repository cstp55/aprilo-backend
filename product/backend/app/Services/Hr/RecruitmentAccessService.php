<?php

namespace App\Services\Hr;

use App\Models\HrApplication;
use App\Models\HrConsultancy;
use App\Models\HrConsultancyClient;
use App\Models\HrJobPosting;
use App\Models\HrServiceAssignment;
use App\Models\User;

class RecruitmentAccessService
{
    public function consultancyForUser(User $user): ?HrConsultancy
    {
        if (! $user->organization_id) {
            return null;
        }

        return HrConsultancy::query()
            ->where('organization_id', $user->organization_id)
            ->where('status', 'active')
            ->first();
    }

    /**
     * Returns organization IDs this user is authorized to operate on.
     * Null means unrestricted (Super Admin).
     *
     * @return array<int, string>|null
     */
    public function accessibleOrganizationIds(User $user): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        $role = $user->role_slug;

        if ($role === 'consultancy_admin') {
            $consultancy = $this->consultancyForUser($user);
            $ids = array_filter([$user->organization_id]);
            if ($consultancy) {
                $clientOrgIds = HrConsultancyClient::query()
                    ->where('consultancy_id', $consultancy->id)
                    ->where('status', 'active')
                    ->pluck('client_organization_id')
                    ->all();
                $ids = array_values(array_unique(array_merge($ids, $clientOrgIds)));
            }

            return $ids;
        }

        if ($role === 'consultancy_recruiter') {
            $assignedClientOrgIds = HrServiceAssignment::query()
                ->where('recruiter_user_id', $user->id)
                ->where('is_active', true)
                ->with('consultancyClient')
                ->get()
                ->filter(fn (HrServiceAssignment $a) => $a->consultancyClient && $a->consultancyClient->status === 'active')
                ->map(fn (HrServiceAssignment $a) => $a->consultancyClient->client_organization_id)
                ->unique()
                ->values()
                ->all();

            return $assignedClientOrgIds;
        }

        return $user->organization_id ? [$user->organization_id] : [];
    }

    public function canAccessOrganization(User $user, string $organizationId): bool
    {
        $allowed = $this->accessibleOrganizationIds($user);

        if ($allowed === null) {
            return true;
        }

        return in_array($organizationId, $allowed, true);
    }

    public function canAccessJob(User $user, HrJobPosting $job): bool
    {
        if (! $this->canAccessOrganization($user, $job->organization_id)) {
            return false;
        }

        if ($user->role_slug === 'consultancy_recruiter') {
            $assignments = HrServiceAssignment::query()
                ->where('recruiter_user_id', $user->id)
                ->where('is_active', true)
                ->whereHas('consultancyClient', fn ($q) => $q->where('client_organization_id', $job->organization_id)->where('status', 'active'))
                ->get();

            if ($assignments->isEmpty()) {
                return false;
            }

            // If any assignment is org-wide (job_posting_id = null), recruiter can access all client jobs.
            // Otherwise must match this specific job_posting_id.
            return $assignments->contains(fn ($a) => $a->job_posting_id === null || $a->job_posting_id === $job->id);
        }

        return true;
    }

    public function canAccessApplication(User $user, HrApplication $application): bool
    {
        if (! $this->canAccessOrganization($user, $application->organization_id)) {
            return false;
        }

        if (in_array($user->role_slug, ['client_admin', 'client_hiring_manager'], true)) {
            return (bool) $application->submitted_to_client;
        }

        if ($user->role_slug === 'consultancy_recruiter' && $application->jobPosting) {
            return $this->canAccessJob($user, $application->jobPosting);
        }

        return true;
    }

    public function isClientPortalRole(User $user): bool
    {
        return in_array($user->role_slug, ['client_admin', 'client_hiring_manager'], true);
    }
}
