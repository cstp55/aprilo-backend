<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrMailMessage extends Model
{
    use HasUuids;

    public const CATEGORIES = [
        'job_application' => 'Job Applications',
        'leave_request' => 'Leave & WFH',
        'onboarding_kyc' => 'Onboarding & eKYC',
        'payroll_benefits' => 'Payroll & Benefits',
        'asset_it_request' => 'IT & Assets',
        'employee_grievance' => 'Grievances & Exits',
        'general_hr' => 'General HR',
    ];

    protected $fillable = [
        'organization_id',
        'mail_connection_id',
        'message_uid',
        'from_name',
        'from_email',
        'subject',
        'body_preview',
        'body_text',
        'category',
        'priority',
        'ai_summary',
        'suggested_action',
        'classification_confidence',
        'is_read',
        'triage_status',
        'received_at',
    ];

    protected $casts = [
        'classification_confidence' => 'float',
        'is_read' => 'boolean',
        'received_at' => 'datetime',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(HrMailConnection::class, 'mail_connection_id');
    }
}
