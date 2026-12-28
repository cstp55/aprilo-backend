<?php

namespace App\Models\Sales;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesDripSequence extends Model
{
    use HasUuids;

    protected $table = 'sales_drip_sequences';

    protected $fillable = [
        'organization_id',
        'name',
        'vertical',
        'trigger_event',
        'is_active',
        'steps',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'steps' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(SalesDripEnrollment::class, 'sequence_id');
    }
}
