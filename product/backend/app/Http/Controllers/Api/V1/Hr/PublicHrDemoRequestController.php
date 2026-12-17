<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrDemoRequest;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicHrDemoRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:160'],
            'work_email' => ['required', 'email', 'max:180'],
            'phone' => ['required', 'string', 'min:7', 'max:40'],
            'organization' => ['required', 'string', 'min:2', 'max:180'],
            'demo_datetime' => ['required', 'date'],
        ]);

        $demoRequest = HrDemoRequest::query()->create([
            'full_name' => trim($validated['full_name']),
            'work_email' => mb_strtolower(trim($validated['work_email'])),
            'phone' => trim($validated['phone']),
            'organization_name' => trim($validated['organization']),
            'demo_scheduled_at' => Carbon::parse($validated['demo_datetime']),
            'status' => 'new',
            'source' => 'aprilo-hr-demo-page',
        ]);

        return response()->json([
            'data' => [
                'id' => $demoRequest->id,
                'full_name' => $demoRequest->full_name,
                'work_email' => $demoRequest->work_email,
                'organization_name' => $demoRequest->organization_name,
                'demo_scheduled_at' => $demoRequest->demo_scheduled_at?->toIso8601String(),
                'status' => $demoRequest->status,
            ],
            'message' => 'Your Aprilo HR demo request has been submitted. Our team will confirm your demo slot shortly.',
        ], 201);
    }
}
