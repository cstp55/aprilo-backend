<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformLicenceEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'licence_id',
        'organization_id',
        'event_type',
        'actor_user_id',
        'reason',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
        ];
    }

    public function licence(): BelongsTo
    {
        return $this->belongsTo(PlatformLicence::class, 'licence_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
