<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Services\Sales\SalesAnalyticsService;
use App\Services\Sales\SalesBootstrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesAnalyticsController extends Controller
{
    public function __construct(
        private readonly SalesBootstrapService $bootstrap,
        private readonly SalesAnalyticsService $analytics,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');
        $this->bootstrap->ensureDefaults($orgId);

        return response()->json($this->analytics->summary($orgId));
    }
}
