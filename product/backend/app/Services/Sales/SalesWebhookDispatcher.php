<?php

namespace App\Services\Sales;

use App\Models\Sales\SalesWebhookDelivery;
use App\Models\Sales\SalesWebhookEndpoint;
use Illuminate\Support\Facades\Http;

class SalesWebhookDispatcher
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatch(string $organizationId, string $event, array $data): void
    {
        $endpoints = SalesWebhookEndpoint::where('organization_id', $organizationId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (SalesWebhookEndpoint $ep): bool => in_array($event, $ep->events ?? [], true));

        if ($endpoints->isEmpty()) {
            return;
        }

        $payload = [
            'event' => $event,
            'organization_id' => $organizationId,
            'timestamp' => now()->toIso8601String(),
            'data' => $data,
        ];
        $encoded = json_encode($payload) ?: '{}';

        foreach ($endpoints as $endpoint) {
            $signature = hash_hmac('sha256', $encoded, $endpoint->secret);
            $statusCode = null;
            $responseBody = null;
            $success = false;

            try {
                $response = Http::timeout(6)
                    ->withHeaders([
                        'X-Aprilo-Event' => $event,
                        'X-Aprilo-Signature-256' => 'sha256='.$signature,
                    ])
                    ->withBody($encoded, 'application/json')
                    ->post($endpoint->url);

                $statusCode = $response->status();
                $responseBody = mb_substr($response->body(), 0, 500);
                $success = $response->successful();
            } catch (\Throwable $e) {
                $responseBody = mb_substr($e->getMessage(), 0, 500);
            }

            SalesWebhookDelivery::create([
                'organization_id' => $organizationId,
                'endpoint_id' => $endpoint->id,
                'event' => $event,
                'payload' => $payload,
                'status_code' => $statusCode,
                'response_body' => $responseBody,
                'success' => $success,
            ]);
        }
    }
}
