<?php

namespace App\Http\Controllers\Api\V1\Commerce;

use App\Http\Controllers\Controller;
use App\Models\EcommerceConnection;
use App\Models\EcommerceProduct;
use App\Models\EcommerceStoreApp;
use App\Models\Organization;
use App\Services\Commerce\Pim\AgenticCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AgenticCatalogController extends Controller
{
    public function __construct(
        private readonly AgenticCatalogService $catalogService
    ) {}

    /**
     * Public Machine-Readable Agentic Catalog Feed (Schema.org JSON-LD + MCP metadata).
     * GET /api/v1/commerce/{orgSlug}/agent-catalog.json
     */
    public function publicAgentCatalog(Request $request, string $orgSlug): JsonResponse
    {
        $organization = $this->resolveOrganization($orgSlug);

        $payload = $this->catalogService->buildAgentCatalogFeed($organization, [
            'vertical' => $request->query('vertical'),
            'category' => $request->query('category'),
            'search' => $request->query('search'),
            'in_stock' => $request->boolean('in_stock'),
            'limit' => $request->query('limit', 100),
        ]);

        $etag = '"' . md5(json_encode($payload['items'])) . '"';

        return response()
            ->json($payload)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * Public White-Label Branded Customer & Delivery App Boot Config.
     * GET /api/v1/commerce/{orgSlug}/app-config
     */
    public function publicAppConfig(string $orgSlug): JsonResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $app = EcommerceStoreApp::query()
            ->where('organization_id', $organization->id)
            ->first();

        $slug = $app?->slug ?: Str::slug($organization->name);

        return response()->json([
            'data' => [
                'organization_id' => $organization->id,
                'slug' => $slug,
                'display_name' => $app?->display_name ?: $organization->name,
                'vertical' => $app?->vertical ?: 'd2c',
                'vertical_label' => EcommerceStoreApp::VERTICALS[$app?->vertical ?: 'd2c'] ?? 'E-Commerce Brand',
                'tagline' => $app?->tagline ?: 'Shop directly from our official store app.',
                'logo_url' => $app?->logo_url ?: asset('logo.png'),
                'theme' => [
                    'primary_color' => $app?->primary_color ?: '#16A765',
                    'accent_color' => $app?->accent_color ?: '#172A35',
                ],
                'currency' => $app?->currency ?: 'INR',
                'features' => [
                    'cod_enabled' => (bool) ($app?->cod_enabled ?? true),
                    'razorpay_enabled' => (bool) ($app?->razorpay_enabled ?? true),
                    'whatsapp_order_enabled' => (bool) ($app?->whatsapp_order_enabled ?? true),
                    'delivery_enabled' => (bool) ($app?->delivery_enabled ?? true),
                    'min_order_amount' => (float) ($app?->min_order_amount ?? 0),
                    'delivery_fee' => (float) ($app?->delivery_fee ?? 0),
                    'serviceable_pincodes' => $app?->serviceable_pincodes_json ?? [],
                ],
                'catalog_feed_url' => url("/api/v1/commerce/{$slug}/agent-catalog.json"),
                'is_active' => (bool) ($app?->is_active ?? true),
            ],
        ]);
    }

    /**
     * Authenticated Tenant PIM: List SKUs.
     */
    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $query = EcommerceProduct::query()
            ->where('organization_id', $orgId);

        if ($vertical = $request->query('vertical_type')) {
            $query->where('vertical_type', $vertical);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
        }

        $products = $query->latest()->paginate(min(100, max(5, (int) $request->query('per_page', 20))));

        return response()->json([
            'data' => $products->items(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'total' => $products->total(),
            ],
        ]);
    }

    /**
     * Authenticated Tenant PIM: Create or upsert a SKU (auto-links default PIM connection if omitted).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $orgId = $user->organization_id;

        $validated = $request->validate([
            'connection_id' => ['nullable', 'uuid', Rule::exists('ecommerce_connections', 'id')->where('organization_id', $orgId)],
            'title' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100'],
            'vertical_type' => ['nullable', Rule::in(['retail', 'grocery', 'restaurant', 'b2b_wholesale', 'd2c'])],
            'category' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'hsn_code' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'inventory_quantity' => ['nullable', 'integer', 'min:0'],
            'unit_label' => ['nullable', 'string', 'max:40'],
            'min_order_qty' => ['nullable', 'integer', 'min:1'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'attributes_json' => ['nullable', 'array'],
            'seo_tags_json' => ['nullable', 'array'],
            'agent_ready' => ['nullable', 'boolean'],
            'auto_enrich' => ['nullable', 'boolean'],
        ]);

        $connectionId = $validated['connection_id'] ?? null;
        if (! $connectionId) {
            $defaultConn = EcommerceConnection::firstOrCreate(
                [
                    'organization_id' => $orgId,
                    'platform' => 'custom',
                    'store_name' => 'Aprilo Native PIM',
                ],
                [
                    'status' => 'connected',
                    'auto_sync_enabled' => true,
                    'sync_interval' => 'realtime',
                ]
            );
            $connectionId = $defaultConn->id;
        }

        $product = EcommerceProduct::updateOrCreate(
            [
                'connection_id' => $connectionId,
                'external_product_id' => strtoupper(trim($validated['sku'])),
            ],
            [
                'organization_id' => $orgId,
                'title' => trim($validated['title']),
                'sku' => strtoupper(trim($validated['sku'])),
                'vertical_type' => $validated['vertical_type'] ?? 'd2c',
                'category' => $validated['category'] ?? null,
                'brand' => $validated['brand'] ?? null,
                'barcode' => $validated['barcode'] ?? null,
                'hsn_code' => $validated['hsn_code'] ?? null,
                'description' => $validated['description'] ?? null,
                'price' => $validated['price'],
                'currency' => strtoupper($validated['currency'] ?? 'INR'),
                'compare_at_price' => $validated['compare_at_price'] ?? null,
                'inventory_quantity' => (int) ($validated['inventory_quantity'] ?? 0),
                'unit_label' => $validated['unit_label'] ?? null,
                'min_order_qty' => (int) ($validated['min_order_qty'] ?? 1),
                'image_url' => $validated['image_url'] ?? null,
                'status' => 'active',
                'attributes_json' => $validated['attributes_json'] ?? null,
                'seo_tags_json' => $validated['seo_tags_json'] ?? null,
                'agent_ready' => (bool) ($validated['agent_ready'] ?? true),
            ]
        );

        if ($request->boolean('auto_enrich')) {
            $product = $this->catalogService->enrichProduct($product);
        }

        return response()->json(['data' => $product], 201);
    }

    /**
     * Authenticated Tenant PIM: Run Agentic PIM enrichment on a single SKU.
     */
    public function enrich(Request $request, EcommerceProduct $product): JsonResponse
    {
        abort_unless($product->organization_id === $request->user()->organization_id, 403);

        $enriched = $this->catalogService->enrichProduct($product);

        return response()->json([
            'data' => $enriched,
            'message' => "SKU '{$enriched->sku}' enriched and ready for agentic catalog feed.",
        ]);
    }

    /**
     * Authenticated Tenant White-Label App Config: Create or update branding & vertical settings.
     */
    public function upsertAppConfig(Request $request): JsonResponse
    {
        $user = $request->user();
        $org = $user->organization;

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:120'],
            'vertical' => ['required', Rule::in(array_keys(EcommerceStoreApp::VERTICALS))],
            'tagline' => ['nullable', 'string', 'max:240'],
            'logo_url' => ['nullable', 'url', 'max:500'],
            'primary_color' => ['nullable', 'string', 'max:16'],
            'accent_color' => ['nullable', 'string', 'max:16'],
            'currency' => ['nullable', 'string', 'max:8'],
            'cod_enabled' => ['nullable', 'boolean'],
            'razorpay_enabled' => ['nullable', 'boolean'],
            'whatsapp_order_enabled' => ['nullable', 'boolean'],
            'delivery_enabled' => ['nullable', 'boolean'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'serviceable_pincodes_json' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $slug = Str::slug($validated['slug'] ?? $validated['display_name'] ?: $org->name);
        if ($slug === '') {
            $slug = 'store-' . Str::lower(Str::random(6));
        }

        $app = EcommerceStoreApp::updateOrCreate(
            ['organization_id' => $org->id],
            array_merge($validated, [
                'slug' => $slug,
                'currency' => strtoupper($validated['currency'] ?? 'INR'),
            ])
        );

        return response()->json(['data' => $app]);
    }

    private function resolveOrganization(string $orgSlug): Organization
    {
        $target = strtolower(trim($orgSlug));

        $app = EcommerceStoreApp::query()->where('slug', $target)->first();
        if ($app && $app->organization) {
            return $app->organization;
        }

        $byId = Organization::query()->where('id', $orgSlug)->first();
        if ($byId) {
            return $byId;
        }

        $match = Organization::query()
            ->get()
            ->first(fn (Organization $o) => Str::slug($o->name) === $target);

        abort_unless($match !== null, 404, 'Commerce storefront not found.');

        return $match;
    }
}
