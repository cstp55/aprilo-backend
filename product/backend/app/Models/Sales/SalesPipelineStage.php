<?php

namespace App\Models\Sales;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesPipelineStage extends Model
{
    use HasUuids;

    protected $table = 'sales_pipeline_stages';

    protected $fillable = [
        'organization_id',
        'name',
        'slug',
        'position',
        'color',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(SalesDeal::class, 'stage_id');
    }
}
