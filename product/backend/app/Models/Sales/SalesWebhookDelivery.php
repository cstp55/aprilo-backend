<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesWebhookDelivery extends Model
{
    use HasUuids;

    protected $table = 'sales_webhook_deliveries';

    protected $fillable = [
        'organization_id',
        'endpoint_id',
        'event',
        'payload',
        'status_code',
        'response_body',
        'success',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status_code' => 'integer',
            'success' => 'boolean',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(SalesWebhookEndpoint::class, 'endpoint_id');
    }
}
