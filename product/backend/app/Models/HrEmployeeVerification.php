<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrEmployeeVerification extends Model
{
    use HasUuids;

    public const TYPES = [
        'pan' => 'PAN Card Verification',
        'aadhaar' => 'Aadhaar / eKYC Verification',
        'education' => 'Education Certificates',
        'bank_account' => 'Bank Account & Cancelled Cheque',
        'bgv' => 'Background Verification (BGV)',
    ];

    protected $fillable = [
        'organization_id',
        'user_id',
        'verification_type',
        'document_number_masked',
        'document_number_hash',
        'storage_disk',
        'storage_path',
        'provider',
        'format_valid',
        'status',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'feedback_notes',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'format_valid' => 'boolean',
            'verified_at' => 'datetime',
            'metadata' => 'array',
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

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
