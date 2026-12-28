<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesWebhookEndpoint extends Model
{
    use HasUuids;

    protected $table = 'sales_webhook_endpoints';

    protected $fillable = [
        'organization_id',
        'url',
        'secret',
        'events',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(SalesWebhookDelivery::class, 'endpoint_id');
    }
}
