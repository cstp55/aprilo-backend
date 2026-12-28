<?php

namespace App\Models\Sales;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesChannel extends Model
{
    use HasUuids;

    protected $table = 'sales_channels';

    protected $fillable = [
        'organization_id',
        'type',
        'label',
        'is_active',
        'phone_number_id',
        'waba_id',
        'access_token_encrypted',
        'app_secret_encrypted',
        'verify_token',
        'widget_public_key',
        'inbound_webhook_key',
        'allowed_origins',
    ];

    protected $hidden = [
        'access_token_encrypted',
        'app_secret_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'allowed_origins' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
