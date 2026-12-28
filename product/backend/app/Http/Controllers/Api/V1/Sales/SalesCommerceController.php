<?php

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\EcommerceConnection;
use App\Models\Product;
use App\Models\Sales\SalesChannel;
use App\Services\Sales\SalesCommerceSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesCommerceController extends Controller
{
    public function __construct(
        private readonly SalesCommerceSyncService $commerce,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $connections = EcommerceConnection::where('organization_id', $orgId)
            ->select(['id', 'platform', 'store_name', 'store_url', 'status', 'auto_sync_enabled', 'last_synced_at', 'created_at'])
            ->latest()
            ->get();

        return response()->json(['connections' => $connections]);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        abort_unless($orgId, 403, 'User is not assigned to an organization.');

        $validated = $request->validate([
            'platform' => ['required', 'in:shopify,magento2'],
            'store_name' => ['required', 'string', 'max:160'],
            'store_url' => ['required', 'url', 'max:300'],
            'api_secret' => ['nullable', 'string', 'max:255'],
            'access_token' => ['nullable', 'string', 'max:500'],
        ]);

        $connection = EcommerceConnection::updateOrCreate(
            [
                'organization_id' => $orgId,
                'platform' => $validated['platform'],
                'store_url' => rtrim($validated['store_url'], '/'),
            ],
            [
                'store_name' => $validated['store_name'],
                'api_secret' => $validated['api_secret'] ?? null,
                'access_token' => $validated['access_token'] ?? null,
                'status' => 'active',
                'auto_sync_enabled' => true,
            ]
        );

        return response()->json([
            'connection' => $connection->only(['id', 'platform', 'store_name', 'store_url', 'status', 'auto_sync_enabled', 'last_synced_at']),
        ], 201);
    }

    /**
     * Public Aprilo Sales product catalog & Razorpay-ready pricing tiers.
     */
    public function catalog(): JsonResponse
    {
        $product = Product::with('plans')
            ->where('slug', 'aprilo-sales')
            ->first();

        return response()->json([
            'product' => $product,
        ]);
    }

    /**
     * Native Shopify webhook endpoint (checkouts/create, orders/create).
     */
    public function handleShopifyWebhook(Request $request, string $organizationId): JsonResponse
    {
        $connection = EcommerceConnection::where('organization_id', $organizationId)
            ->where('platform', 'shopify')
            ->where('status', 'active')
            ->first();

        if (! $connection) {
            return response()->json(['error' => 'Shopify connector not configured for organization'], 404);
        }

        $rawBody = $request->getContent();
        if (! empty($connection->api_secret)) {
            $hmac = $request->header('X-Shopify-Hmac-Sha256');
            if (! $this->commerce->verifyShopifyHmac($rawBody, $hmac, $connection->api_secret)) {
                return response()->json(['error' => 'Invalid Shopify HMAC signature'], 401);
            }
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid Shopify JSON payload'], 400);
        }

        $topic = (string) ($request->header('X-Shopify-Topic') ?: 'checkouts/create');
        $result = $this->commerce->handleShopifyEvent($organizationId, $topic, $payload);

        return response()->json($result, 200);
    }

    /**
     * Native Magento 2 webhook endpoint (sales_order_place_after, quote_abandoned).
     */
    public function handleMagentoWebhook(Request $request, string $organizationId): JsonResponse
    {
        $apiKey = $request->header('X-Aprilo-Key');
        $channel = SalesChannel::where('organization_id', $organizationId)
            ->where('inbound_webhook_key', $apiKey)
            ->where('is_active', true)
            ->first();

        if (! $channel) {
            return response()->json(['error' => 'Unauthorized Magento 2 webhook'], 403);
        }

        $validated = $request->validate([
            'event' => ['required', 'in:sales_order_place_after,quote_abandoned'],
            'increment_id' => ['nullable', 'string', 'max:120'],
            'quote_id' => ['nullable', 'string', 'max:120'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:160'],
            'grand_total' => ['required', 'numeric', 'min:0'],
        ]);

        $result = $this->commerce->handleMagentoEvent($organizationId, $validated);

        return response()->json($result, 200);
    }
}
