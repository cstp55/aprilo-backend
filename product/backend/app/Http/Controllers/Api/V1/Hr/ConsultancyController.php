<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrConsultancy;
use App\Models\HrConsultancyClient;
use App\Models\HrJobPosting;
use App\Models\HrServiceAssignment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ConsultancyController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:120', 'unique:hr_consultancies,slug'],
            'branding' => ['nullable', 'array'],
        ]);

        $consultancy = HrConsultancy::firstOrCreate(
            ['organization_id' => $user->organization_id],
            [
                'name' => trim($validated['name']),
                'slug' => $validated['slug'] ?? Str::slug($validated['name']) . '-' . Str::lower(Str::random(4)),
                'status' => 'active',
                'branding' => $validated['branding'] ?? null,
            ]
        );

        return response()->json(['data' => $consultancy], 201);
    }

    public function clients(Request $request, HrConsultancy $consultancy): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $consultancy->organization_id === $user->organization_id, 403);

        $clients = HrConsultancyClient::query()
            ->with(['clientOrganization', 'serviceAssignments.recruiter:id,name,email'])
            ->where('consultancy_id', $consultancy->id)
            ->latest()
            ->get();

        return response()->json(['data' => $clients]);
    }

    public function storeClient(Request $request, HrConsultancy $consultancy): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $consultancy->organization_id === $user->organization_id, 403);

        $validated = $request->validate([
            'client_organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
            'client_name' => ['required_without:client_organization_id', 'string', 'max:150'],
            'career_portal_authorized' => ['nullable', 'boolean'],
        ]);

        $clientOrgId = $validated['client_organization_id'] ?? Organization::create([
            'name' => trim($validated['client_name']),
            'status' => 'active',
        ])->id;

        $client = HrConsultancyClient::firstOrCreate(
            [
                'consultancy_id' => $consultancy->id,
                'client_organization_id' => $clientOrgId,
            ],
            [
                'status' => 'active',
                'career_portal_authorized' => (bool) ($validated['career_portal_authorized'] ?? false),
            ]
        );

        return response()->json(['data' => $client->load('clientOrganization')], 201);
    }

    public function assignRecruiter(Request $request, HrConsultancy $consultancy): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $consultancy->organization_id === $user->organization_id, 403);

        $validated = $request->validate([
            'consultancy_client_id' => [
                'required',
                'uuid',
                Rule::exists('hr_consultancy_clients', 'id')->where('consultancy_id', $consultancy->id),
            ],
            'recruiter_user_id' => [
                'required',
                'uuid',
                Rule::exists('users', 'id')->where('organization_id', $consultancy->organization_id),
            ],
            'job_posting_id' => ['nullable', 'uuid', 'exists:hr_job_postings,id'],
            'assignment_role' => ['nullable', Rule::in(['lead', 'recruiter', 'reviewer'])],
        ]);

        if (! empty($validated['job_posting_id'])) {
            $client = HrConsultancyClient::findOrFail($validated['consultancy_client_id']);
            $job = HrJobPosting::findOrFail($validated['job_posting_id']);
            abort_unless($job->organization_id === $client->client_organization_id, 422, 'Job does not belong to the selected client organization.');
        }

        $assignment = HrServiceAssignment::create([
            'consultancy_client_id' => $validated['consultancy_client_id'],
            'recruiter_user_id' => $validated['recruiter_user_id'],
            'job_posting_id' => $validated['job_posting_id'] ?? null,
            'assignment_role' => $validated['assignment_role'] ?? 'recruiter',
            'is_active' => true,
        ]);

        return response()->json(['data' => $assignment->load(['recruiter:id,name,email', 'consultancyClient.clientOrganization'])], 201);
    }
}
