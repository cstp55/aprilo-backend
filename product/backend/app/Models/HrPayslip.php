<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrPayslip extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'user_id',
        'payslip_number',
        'pay_year',
        'pay_month',
        'currency',
        'tax_regime',
        'basic_salary',
        'hra',
        'special_allowance',
        'bonus_or_reimbursements',
        'gross_pay',
        'pf_deduction',
        'professional_tax',
        'tds_tax',
        'other_deductions',
        'total_deductions',
        'net_pay',
        'working_days',
        'paid_days',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'released_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'pay_year' => 'integer',
            'pay_month' => 'integer',
            'basic_salary' => 'integer',
            'hra' => 'integer',
            'special_allowance' => 'integer',
            'bonus_or_reimbursements' => 'integer',
            'gross_pay' => 'integer',
            'pf_deduction' => 'integer',
            'professional_tax' => 'integer',
            'tds_tax' => 'integer',
            'other_deductions' => 'integer',
            'total_deductions' => 'integer',
            'net_pay' => 'integer',
            'working_days' => 'integer',
            'paid_days' => 'integer',
            'approved_at' => 'datetime',
            'released_at' => 'datetime',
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
