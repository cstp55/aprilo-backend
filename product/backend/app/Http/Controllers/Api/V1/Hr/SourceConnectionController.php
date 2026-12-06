<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrSourceConnection;
use App\Services\Hr\Connectors\RecruitmentConnectorRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SourceConnectionController extends Controller
{
    public function __construct(
        private readonly RecruitmentConnectorRegistry $registry
    ) {}

    public function index(Request $request): JsonResponse
    {
        $connections = $this->registry->ensureDefaultConnections($request->user()->organization);

        return response()->json([
            'data' => $connections,
        ]);
    }

    public function test(Request $request, HrSourceConnection $sourceConnection): JsonResponse
    {
        if ($sourceConnection->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: source connection belongs to another organization.');
        }

        $result = $this->registry->testConnection($sourceConnection);

        return response()->json([
            'data' => $result,
            'connection' => $sourceConnection->fresh(),
        ]);
    }
}
