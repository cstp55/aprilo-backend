<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrEmployeeInsurance extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'user_id',
        'provider_name',
        'policy_number',
        'plan_name',
        'coverage_type',
        'sum_insured',
        'employer_premium',
        'employee_premium',
        'currency',
        'dependents_json',
        'effective_from',
        'effective_to',
        'status',
        'ecard_url',
        'notes',
        'managed_by',
    ];

    protected function casts(): array
    {
        return [
            'sum_insured' => 'integer',
            'employer_premium' => 'integer',
            'employee_premium' => 'integer',
            'dependents_json' => 'array',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
