<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcommerceStoreApp extends Model
{
    use HasUuids;

    public const VERTICALS = [
        'grocery' => 'Grocery Store',
        'restaurant' => 'Restaurant & Cloud Kitchen',
        'shopkeeper' => 'Local Retail / Shopkeeper',
        'distributor' => 'Distributor & Wholesaler (TradeFlow)',
        'd2c' => 'E-Commerce Brand (Magento / Shopify / WooCommerce)',
    ];

    protected $fillable = [
        'organization_id',
        'slug',
        'display_name',
        'vertical',
        'tagline',
        'logo_url',
        'primary_color',
        'accent_color',
        'currency',
        'cod_enabled',
        'razorpay_enabled',
        'whatsapp_order_enabled',
        'delivery_enabled',
        'min_order_amount',
        'delivery_fee',
        'serviceable_pincodes_json',
        'config_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cod_enabled' => 'boolean',
            'razorpay_enabled' => 'boolean',
            'whatsapp_order_enabled' => 'boolean',
            'delivery_enabled' => 'boolean',
            'is_active' => 'boolean',
            'min_order_amount' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'serviceable_pincodes_json' => 'array',
            'config_json' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
