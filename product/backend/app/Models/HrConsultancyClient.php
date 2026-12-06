<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrConsultancyClient extends Model
{
    use HasUuids;

    protected $fillable = [
        'consultancy_id',
        'client_organization_id',
        'status',
        'career_portal_authorized',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'career_portal_authorized' => 'boolean',
            'settings' => 'array',
        ];
    }

    public function consultancy(): BelongsTo
    {
        return $this->belongsTo(HrConsultancy::class, 'consultancy_id');
    }

    public function clientOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'client_organization_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(HrClientContact::class, 'consultancy_client_id');
    }

    public function serviceAssignments(): HasMany
    {
        return $this->hasMany(HrServiceAssignment::class, 'consultancy_client_id');
    }
}
