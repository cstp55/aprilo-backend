<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrApplication;
use App\Models\HrOffer;
use App\Services\Hr\OfferService;
use App\Services\Hr\RecruitmentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OfferController extends Controller
{
    public function __construct(
        private readonly OfferService $offers,
        private readonly RecruitmentAccessService $access
    ) {}

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'application_id' => ['required', 'uuid', 'exists:hr_applications,id'],
            'template_id' => ['nullable', 'uuid', 'exists:hr_document_templates,id'],
            'designation' => ['required', 'string', 'max:150'],
            'compensation_json' => ['required', 'array'],
            'currency' => ['nullable', 'string', 'size:3'],
            'joining_date' => ['required', 'date'],
            'reporting_manager_id' => ['nullable', 'uuid', 'exists:users,id'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $application = HrApplication::findOrFail($validated['application_id']);
        abort_unless($this->access->canAccessApplication($user, $application), 403);

        $offer = $this->offers->createDraft($application, $validated, $user);

        return response()->json(['data' => $offer], 201);
    }

    public function show(Request $request, HrOffer $offer): JsonResponse
    {
        abort_unless($this->access->canAccessApplication($request->user(), $offer->application), 403);

        return response()->json([
            'data' => $offer->load(['application.candidate:id,name,email', 'approvals.approver:id,name,email']),
        ]);
    }

    public function submitApproval(Request $request, HrOffer $offer): JsonResponse
    {
        abort_unless($this->access->canAccessApplication($request->user(), $offer->application), 403);

        return response()->json(['data' => $this->offers->submitForApproval($offer)]);
    }

    public function decideApproval(Request $request, HrOffer $offer): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessApplication($user, $offer->application), 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->offers->decideApproval($offer, $validated['decision'], $user, $validated['comments'] ?? null);

        return response()->json(['data' => $updated]);
    }

    public function send(Request $request, HrOffer $offer): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canAccessApplication($user, $offer->application), 403);

        return response()->json(['data' => $this->offers->sendOffer($offer, $user)]);
    }
}
