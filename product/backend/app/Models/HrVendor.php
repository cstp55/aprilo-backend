<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrVendor extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'name',
        'category',
        'contact_name',
        'contact_email',
        'contact_phone',
        'gst_or_tax_id',
        'status',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
