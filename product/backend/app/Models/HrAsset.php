<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrAsset extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'vendor_id',
        'purchase_order_id',
        'assigned_to_user_id',
        'department_id',
        'asset_code',
        'name',
        'category',
        'manufacturer',
        'model_name',
        'serial_number',
        'purchase_date',
        'purchase_cost',
        'current_book_value',
        'currency',
        'warranty_expiry_date',
        'location',
        'condition',
        'status',
        'assigned_at',
        'employee_acknowledged',
        'notes',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'warranty_expiry_date' => 'date',
        'assigned_at' => 'datetime',
        'purchase_cost' => 'integer',
        'current_book_value' => 'integer',
        'employee_acknowledged' => 'boolean',
    ];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(HrVendor::class, 'vendor_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(HrPurchaseOrder::class, 'purchase_order_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(HrAssetEvent::class, 'asset_id')->latest();
    }
}
