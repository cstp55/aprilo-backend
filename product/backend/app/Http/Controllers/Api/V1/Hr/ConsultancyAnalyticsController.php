<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrAiUsageLog;
use App\Models\HrApplication;
use App\Models\HrConsultancyClient;
use App\Models\HrInterview;
use App\Models\HrJobPosting;
use App\Models\HrOffer;
use App\Services\Hr\RecruitmentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConsultancyAnalyticsController extends Controller
{
    public function __construct(
        private readonly RecruitmentAccessService $access
    ) {}

    public function recruitment(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedOrgIds = $this->access->accessibleOrganizationIds($user);

        $scope = function ($query) use ($allowedOrgIds) {
            if ($allowedOrgIds !== null) {
                $query->whereIn('organization_id', $allowedOrgIds);
            }

            return $query;
        };

        $consultancy = $this->access->consultancyForUser($user);
        $activeClients = $consultancy
            ? HrConsultancyClient::where('consultancy_id', $consultancy->id)->where('status', 'active')->count()
            : 0;

        $appQuery = $scope(HrApplication::query());
        if ($this->access->isClientPortalRole($user)) {
            $appQuery->where('submitted_to_client', true);
        }

        $applications = $appQuery->get();
        $stageFunnel = $applications->groupBy('stage')->map->count()->all();

        $offersSent = $scope(HrOffer::query())->whereIn('status', ['sent', 'accepted', 'declined'])->count();
        $offersAccepted = $scope(HrOffer::query())->where('status', 'accepted')->count();

        return response()->json([
            'data' => [
                'active_clients' => $activeClients,
                'active_vacancies' => $scope(HrJobPosting::query())->whereIn('status', ['open', 'published'])->count(),
                'total_applications' => $applications->count(),
                'submitted_to_client_count' => $applications->where('submitted_to_client', true)->count(),
                'interviews_scheduled' => $scope(HrInterview::query())->count(),
                'interviews_completed' => $scope(HrInterview::query())->where('status', 'completed')->count(),
                'offers_released' => $offersSent,
                'offers_accepted' => $offersAccepted,
                'placements' => $applications->where('stage', 'hired')->count(),
                'offer_acceptance_rate_percent' => $offersSent > 0 ? (int) round(($offersAccepted / $offersSent) * 100) : 0,
                'stage_funnel' => $stageFunnel,
                'ai_calls_count' => $scope(HrAiUsageLog::query())->count(),
            ],
        ]);
    }
}
