<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrOrganizationSetting extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'company_display_name',
        'company_tagline',
        'logo_path',
        'primary_color',
        'secondary_color',
        'signatory_name',
        'signatory_title',
        'company_address',
        'registration_number',
        'subscription_status',
        'demo_expires_at',
        'activation_request_status',
        'activation_request_note',
        'activation_requested_at',
        'super_admin_response_message',
        'super_admin_responded_at',
        'connector_settings',
    ];

    protected $casts = [
        'demo_expires_at' => 'datetime',
        'activation_requested_at' => 'datetime',
        'super_admin_responded_at' => 'datetime',
        'connector_settings' => 'array',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isDemoExpired(): bool
    {
        if ($this->subscription_status === 'demo_expired' || $this->subscription_status === 'suspended') {
            return true;
        }

        if ($this->subscription_status === 'demo_active' && $this->demo_expires_at && $this->demo_expires_at->isPast()) {
            return true;
        }

        return false;
    }
}
