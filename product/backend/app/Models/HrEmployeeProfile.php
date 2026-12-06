<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrEmployeeProfile extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'user_id',
        'department_id',
        'manager_id',
        'designation',
        'employment_type',
        'work_mode',
        'work_location',
        'joining_date',
        'probation_end_date',
        'exit_date',
        'employment_status',
        'emergency_contact_name',
        'emergency_contact_phone',
        'pan_number',
        'uan_number',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'probation_end_date' => 'date',
            'exit_date' => 'date',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
