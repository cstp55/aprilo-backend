<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Services\Hr\HrCopilotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HrCopilotController extends Controller
{
    public function __construct(
        private readonly HrCopilotService $copilot
    ) {}

    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:2', 'max:1500'],
        ]);

        $user = $request->user();
        $result = $this->copilot->handlePrompt($user->organization, $user, $validated['prompt']);

        return response()->json([
            'data' => $result,
        ]);
    }
}
