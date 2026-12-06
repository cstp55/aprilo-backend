<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrClientContact extends Model
{
    use HasUuids;

    protected $fillable = [
        'consultancy_client_id',
        'user_id',
        'name',
        'email',
        'phone',
        'role_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function consultancyClient(): BelongsTo
    {
        return $this->belongsTo(HrConsultancyClient::class, 'consultancy_client_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
