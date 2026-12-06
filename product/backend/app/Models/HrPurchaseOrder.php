<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrPurchaseOrder extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'vendor_id',
        'requested_by',
        'approved_by',
        'po_number',
        'title',
        'asset_category',
        'quantity',
        'unit_cost',
        'total_amount',
        'currency',
        'inventory_checked',
        'available_stock_at_request',
        'status',
        'line_items',
        'justification',
        'approved_at',
        'received_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_cost' => 'integer',
        'total_amount' => 'integer',
        'inventory_checked' => 'boolean',
        'available_stock_at_request' => 'integer',
        'line_items' => 'array',
        'approved_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(HrVendor::class, 'vendor_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
