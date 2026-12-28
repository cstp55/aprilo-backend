<?php

namespace App\Services\Commerce\Pim;

use App\Models\EcommerceProduct;
use App\Models\EcommerceStoreApp;
use App\Models\Organization;
use Illuminate\Support\Str;

class AgenticCatalogService
{
    /**
     * Enrich a PIM product with normalized structured attributes and SEO/agent tags.
     * Guardrail: never mutates live price, currency, or tax/HSN values silently.
     */
    public function enrichProduct(EcommerceProduct $product): EcommerceProduct
    {
        $title = trim((string) $product->title);
        $description = trim((string) ($product->description ?? ''));
        $vertical = $product->vertical_type ?: 'd2c';

        $existingAttrs = is_array($product->attributes_json) ? $product->attributes_json : [];
        $existingTags = is_array($product->seo_tags_json) ? $product->seo_tags_json : [];

        // Extract lightweight structured tokens deterministically (fast, zero external latency)
        $tokens = collect(preg_split('/[\s,\-\/\|]+/', strtolower($title . ' ' . ($product->category ?? '') . ' ' . ($product->brand ?? ''))))
            ->filter(fn ($t) => strlen($t) >= 3)
            ->unique()
            ->take(12)
            ->values()
            ->all();

        $mergedTags = array_values(array_unique(array_merge($existingTags, $tokens)));

        $normalizedAttrs = array_merge([
            'vertical' => $vertical,
            'unit_label' => $product->unit_label ?: ($vertical === 'grocery' ? '1 pack' : '1 unit'),
            'min_order_qty' => (int) ($product->min_order_qty ?: 1),
            'availability' => $product->inventory_quantity > 0 ? 'InStock' : 'OutOfStock',
            'machine_readable_summary' => $description !== ''
                ? Str::limit(strip_tags($description), 220)
                : "{$title} available from Aprilo Agentic Commerce catalog.",
            'enriched_at' => now()->toIso8601String(),
        ], $existingAttrs);

        $product->update([
            'category' => $product->category ?: $this->inferCategory($title, $vertical),
            'attributes_json' => $normalizedAttrs,
            'seo_tags_json' => $mergedTags,
            'ai_enrichment_status' => 'enriched',
            'agent_ready' => true,
        ]);

        return $product->fresh();
    }

    /**
     * Produce a Schema.org Product + Offer JSON-LD object for SEO & AI shopping agents.
     */
    public function toSchemaOrgJsonLd(
        EcommerceProduct $product,
        Organization $organization,
        ?EcommerceStoreApp $storeApp = null
    ): array {
        $currency = strtoupper((string) ($product->currency ?: $storeApp?->currency ?: 'INR'));
        $brandName = $product->brand ?: ($storeApp?->display_name ?: $organization->name);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'sku' => $product->sku ?: $product->external_product_id,
            'name' => $product->title,
            'description' => strip_tags((string) ($product->description ?: $product->title)),
            'category' => $product->category ?: 'General',
            'brand' => [
                '@type' => 'Brand',
                'name' => $brandName,
            ],
            'image' => $product->image_url ? [$product->image_url] : [],
            'gtin' => $product->barcode ?: null,
            'offers' => [
                '@type' => 'Offer',
                'priceCurrency' => $currency,
                'price' => number_format((float) $product->price, 2, '.', ''),
                'availability' => $product->inventory_quantity > 0
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'eligibleQuantity' => [
                    '@type' => 'QuantitativeValue',
                    'minValue' => (int) ($product->min_order_qty ?: 1),
                    'unitText' => $product->unit_label ?: 'unit',
                ],
                'seller' => [
                    '@type' => 'Organization',
                    'name' => $storeApp?->display_name ?: $organization->name,
                ],
            ],
        ];
    }

    /**
     * Build the full machine-readable Agentic Commerce Catalog Feed (JSON-LD + MCP metadata).
     */
    public function buildAgentCatalogFeed(Organization $organization, array $filters = []): array
    {
        $storeApp = EcommerceStoreApp::query()
            ->where('organization_id', $organization->id)
            ->first();

        $query = EcommerceProduct::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->where('agent_ready', true);

        if (! empty($filters['vertical'])) {
            $query->where('vertical_type', $filters['vertical']);
        }
        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if (! empty($filters['in_stock'])) {
            $query->where('inventory_quantity', '>', 0);
        }
        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $query->where(function ($q) use ($s): void {
                $q->where('title', 'like', "%{$s}%")
                    ->orWhere('sku', 'like', "%{$s}%")
                    ->orWhere('category', 'like', "%{$s}%")
                    ->orWhere('brand', 'like', "%{$s}%");
            });
        }

        $products = $query->latest()->limit(min(200, max(1, (int) ($filters['limit'] ?? 100))))->get();
        $orgSlug = $storeApp?->slug ?: Str::slug($organization->name);

        return [
            'schema_version' => '1.0',
            'protocol' => 'aprilo-agentic-catalog-mcp',
            'generated_at' => now()->toIso8601String(),
            'merchant' => [
                'organization_id' => $organization->id,
                'slug' => $orgSlug,
                'name' => $storeApp?->display_name ?: $organization->name,
                'vertical' => $storeApp?->vertical ?: 'd2c',
                'currency' => $storeApp?->currency ?: 'INR',
                'capabilities' => [
                    'cod_enabled' => (bool) ($storeApp?->cod_enabled ?? true),
                    'razorpay_enabled' => (bool) ($storeApp?->razorpay_enabled ?? true),
                    'whatsapp_order_enabled' => (bool) ($storeApp?->whatsapp_order_enabled ?? true),
                    'delivery_enabled' => (bool) ($storeApp?->delivery_enabled ?? true),
                ],
                'app_config_url' => url("/api/v1/commerce/{$orgSlug}/app-config"),
            ],
            'total_items' => $products->count(),
            'items' => $products->map(fn (EcommerceProduct $p) => [
                'id' => $p->id,
                'sku' => $p->sku ?: $p->external_product_id,
                'title' => $p->title,
                'vertical_type' => $p->vertical_type ?: 'd2c',
                'category' => $p->category ?: 'General',
                'brand' => $p->brand,
                'barcode' => $p->barcode,
                'hsn_code' => $p->hsn_code,
                'price' => (float) $p->price,
                'compare_at_price' => $p->compare_at_price !== null ? (float) $p->compare_at_price : null,
                'currency' => $p->currency ?: ($storeApp?->currency ?: 'INR'),
                'inventory_quantity' => (int) $p->inventory_quantity,
                'in_stock' => $p->inventory_quantity > 0,
                'unit_label' => $p->unit_label ?: '1 unit',
                'min_order_qty' => (int) ($p->min_order_qty ?: 1),
                'image_url' => $p->image_url,
                'ai_enrichment_status' => $p->ai_enrichment_status ?: 'pending',
                'attributes' => $p->attributes_json ?? [],
                'seo_tags' => $p->seo_tags_json ?? [],
                'json_ld' => $this->toSchemaOrgJsonLd($p, $organization, $storeApp),
            ])->values()->all(),
        ];
    }

    private function inferCategory(string $title, string $vertical): string
    {
        $lower = strtolower($title);
        if ($vertical === 'restaurant') {
            return str_contains($lower, 'biryani') || str_contains($lower, 'thali') ? 'Main Course' : 'Menu Item';
        }
        if ($vertical === 'grocery') {
            return str_contains($lower, 'rice') || str_contains($lower, 'atta') || str_contains($lower, 'oil') ? 'Staples & Grains' : 'Daily Essentials';
        }
        if ($vertical === 'b2b_wholesale') {
            return 'Wholesale Supply';
        }

        return 'General Merchandise';
    }
}
