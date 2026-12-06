<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrRequirementSkill extends Model
{
    use HasUuids;
    protected $fillable = [
        'organization_id',
        'requirement_id',
        'skill_name',
        'category',
        'weight',
        'min_years',
        'synonyms',
    ];

    protected $casts = [
        'weight' => 'integer',
        'min_years' => 'float',
        'synonyms' => 'array',
    ];

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(HrHiringRequirement::class, 'requirement_id');
    }
}
