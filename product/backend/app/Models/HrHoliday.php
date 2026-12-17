<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrHoliday extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'name',
        'holiday_date',
        'year',
        'type',
        'location',
        'is_optional',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'date',
            'year' => 'integer',
            'is_optional' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
