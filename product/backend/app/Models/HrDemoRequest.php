<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HrDemoRequest extends Model
{
    use HasUuids;

    protected $fillable = [
        'full_name',
        'work_email',
        'phone',
        'organization_name',
        'demo_scheduled_at',
        'status',
        'source',
        'super_admin_notes',
    ];

    protected $casts = [
        'demo_scheduled_at' => 'datetime',
    ];
}
