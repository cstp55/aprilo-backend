<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcommerceProduct extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'connection_id',
        'external_product_id',
        'title',
        'sku',
        'vertical_type',
        'category',
        'brand',
        'barcode',
        'hsn_code',
        'description',
        'price',
        'currency',
        'compare_at_price',
        'inventory_quantity',
        'unit_label',
        'min_order_qty',
        'image_url',
        'status',
        'raw_data',
        'attributes_json',
        'seo_tags_json',
        'ai_enrichment_status',
        'agent_ready',
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'inventory_quantity' => 'integer',
            'min_order_qty' => 'integer',
            'raw_data' => 'array',
            'attributes_json' => 'array',
            'seo_tags_json' => 'array',
            'agent_ready' => 'boolean',
            'embedding' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(EcommerceConnection::class, 'connection_id');
    }
}
