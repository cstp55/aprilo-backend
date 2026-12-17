<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrCandidate;
use App\Models\HrEmployeeInsurance;
use App\Models\HrExpenseClaim;
use App\Models\HrHoliday;
use App\Models\HrPayslip;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class HrPayrollBenefitsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $org = $request->user()->organization;
        $orgId = $org->id;
        $year = (int) $request->query('year', now()->year);

        $payslips = HrPayslip::query()
            ->with(['employee:id,name,email', 'approver:id,name'])
            ->where('organization_id', $orgId)
            ->orderByDesc('pay_year')
            ->orderByDesc('pay_month')
            ->latest()
            ->limit(80)
            ->get();

        $expenses = HrExpenseClaim::query()
            ->with(['employee:id,name,email', 'reviewer:id,name'])
            ->where('organization_id', $orgId)
            ->latest()
            ->limit(80)
            ->get();

        $holidays = HrHoliday::query()
            ->where('organization_id', $orgId)
            ->when($year > 2000, fn ($q) => $q->where('year', $year))
            ->orderBy('holiday_date')
            ->get();

        $insurances = HrEmployeeInsurance::query()
            ->with(['employee:id,name,email'])
            ->where('organization_id', $orgId)
            ->latest()
            ->limit(80)
            ->get();

        $employees = User::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->limit(150)
            ->get(['id', 'name', 'email']);

        $payrollStats = DB::table('hr_payslips')
            ->where('organization_id', $orgId)
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN status IN ('draft', 'pending_approval') THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released_count,
                COALESCE(SUM(CASE WHEN status = 'released' THEN net_pay ELSE 0 END), 0) as total_released_net
            ")
            ->first();

        $expenseStats = DB::table('hr_expense_claims')
            ->where('organization_id', $orgId)
            ->selectRaw("
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending_amount,
                COALESCE(SUM(CASE WHEN status IN ('approved', 'reimbursed') THEN amount ELSE 0 END), 0) as approved_amount
            ")
            ->first();

        $activeInsurances = DB::table('hr_employee_insurances')
            ->where('organization_id', $orgId)
            ->where('status', 'active')
            ->count();

        $upcomingHolidays = DB::table('hr_holidays')
            ->where('organization_id', $orgId)
            ->whereDate('holiday_date', '>=', now()->toDateString())
            ->count();

        $orgSlug = Str::slug($org->name);

        return response()->json([
            'organization' => [
                'id' => $org->id,
                'name' => $org->name,
                'slug' => $orgSlug,
                'portal_path_url' => url("/org/{$orgSlug}"),
                'portal_subdomain_url' => "https://{$orgSlug}.apriloinfotech.com",
            ],
            'kpis' => [
                'pending_payslips' => (int) ($payrollStats->pending_count ?? 0),
                'released_payslips' => (int) ($payrollStats->released_count ?? 0),
                'total_released_net' => (int) ($payrollStats->total_released_net ?? 0),
                'pending_expenses_count' => (int) ($expenseStats->pending_count ?? 0),
                'pending_expenses_amount' => (int) ($expenseStats->pending_amount ?? 0),
                'approved_expenses_amount' => (int) ($expenseStats->approved_amount ?? 0),
                'upcoming_holidays' => (int) $upcomingHolidays,
                'active_insurances' => (int) $activeInsurances,
            ],
            'payslips' => $payslips,
            'expenses' => $expenses,
            'holidays' => $holidays,
            'insurances' => $insurances,
            'employees' => $employees,
        ]);
    }

    public function storePayslip(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $validated = $request->validate([
            'user_id' => ['required', 'uuid'],
            'pay_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'pay_month' => ['required', 'integer', 'min:1', 'max:12'],
            'tax_regime' => ['nullable', 'in:new,old'],
            'basic_salary' => ['required', 'integer', 'min:0'],
            'hra' => ['nullable', 'integer', 'min:0'],
            'special_allowance' => ['nullable', 'integer', 'min:0'],
            'bonus_or_reimbursements' => ['nullable', 'integer', 'min:0'],
            'pf_deduction' => ['nullable', 'integer', 'min:0'],
            'professional_tax' => ['nullable', 'integer', 'min:0'],
            'tds_tax' => ['nullable', 'integer', 'min:0'],
            'other_deductions' => ['nullable', 'integer', 'min:0'],
            'working_days' => ['nullable', 'integer', 'min:1', 'max:31'],
            'paid_days' => ['nullable', 'integer', 'min:0', 'max:31'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        User::query()->where('organization_id', $orgId)->findOrFail($validated['user_id']);

        $basic = (int) $validated['basic_salary'];
        $hra = (int) ($validated['hra'] ?? 0);
        $special = (int) ($validated['special_allowance'] ?? 0);
        $bonus = (int) ($validated['bonus_or_reimbursements'] ?? 0);
        $gross = $basic + $hra + $special + $bonus;

        $pf = (int) ($validated['pf_deduction'] ?? 0);
        $pt = (int) ($validated['professional_tax'] ?? 0);
        $tds = (int) ($validated['tds_tax'] ?? 0);
        $other = (int) ($validated['other_deductions'] ?? 0);
        $deductions = $pf + $pt + $tds + $other;
        $net = max(0, $gross - $deductions);

        $periodCode = sprintf('%04d%02d', $validated['pay_year'], $validated['pay_month']);
        $seq = HrPayslip::query()->where('organization_id', $orgId)->count() + 1001;

        $payslip = HrPayslip::query()->updateOrCreate(
            [
                'organization_id' => $orgId,
                'user_id' => $validated['user_id'],
                'pay_year' => (int) $validated['pay_year'],
                'pay_month' => (int) $validated['pay_month'],
            ],
            [
                'payslip_number' => "PAY-{$periodCode}-{$seq}",
                'tax_regime' => $validated['tax_regime'] ?? 'new',
                'basic_salary' => $basic,
                'hra' => $hra,
                'special_allowance' => $special,
                'bonus_or_reimbursements' => $bonus,
                'gross_pay' => $gross,
                'pf_deduction' => $pf,
                'professional_tax' => $pt,
                'tds_tax' => $tds,
                'other_deductions' => $other,
                'total_deductions' => $deductions,
                'net_pay' => $net,
                'working_days' => (int) ($validated['working_days'] ?? 22),
                'paid_days' => (int) ($validated['paid_days'] ?? 22),
                'status' => 'pending_approval',
                'created_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return response()->json([
            'message' => "Payslip {$payslip->payslip_number} generated and queued for approval.",
            'data' => $payslip->load(['employee:id,name,email', 'approver:id,name']),
        ], 201);
    }

    public function approvePayslip(Request $request, HrPayslip $payslip): JsonResponse
    {
        if ($payslip->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: payslip belongs to another organization.');
        }

        $payslip->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return response()->json([
            'message' => "Payslip {$payslip->payslip_number} approved.",
            'data' => $payslip->fresh(['employee:id,name,email', 'approver:id,name']),
        ]);
    }

    public function releasePayslip(Request $request, HrPayslip $payslip): JsonResponse
    {
        if ($payslip->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: payslip belongs to another organization.');
        }

        $payslip->update([
            'status' => 'released',
            'approved_by' => $payslip->approved_by ?: $request->user()->id,
            'approved_at' => $payslip->approved_at ?: now(),
            'released_at' => now(),
        ]);

        return response()->json([
            'message' => "Payslip {$payslip->payslip_number} released to Employee Portal.",
            'data' => $payslip->fresh(['employee:id,name,email', 'approver:id,name']),
        ]);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $validated = $request->validate([
            'user_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:travel,meals,equipment,medical,software,client_entertainment,other'],
            'expense_date' => ['required', 'date'],
            'amount' => ['required', 'integer', 'min:1'],
            'receipt_reference' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $targetUserId = $validated['user_id'] ?? $request->user()->id;
        User::query()->where('organization_id', $orgId)->findOrFail($targetUserId);

        $seq = HrExpenseClaim::query()->where('organization_id', $orgId)->count() + 1001;

        $claim = HrExpenseClaim::query()->create([
            'organization_id' => $orgId,
            'user_id' => $targetUserId,
            'claim_number' => 'EXP-' . $seq,
            'title' => trim($validated['title']),
            'category' => $validated['category'],
            'expense_date' => $validated['expense_date'],
            'amount' => (int) $validated['amount'],
            'receipt_reference' => $validated['receipt_reference'] ?? null,
            'description' => $validated['description'] ?? null,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => "Expense claim {$claim->claim_number} submitted.",
            'data' => $claim->load(['employee:id,name,email', 'reviewer:id,name']),
        ], 201);
    }

    public function decideExpense(Request $request, HrExpenseClaim $expense): JsonResponse
    {
        if ($expense->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: expense claim belongs to another organization.');
        }

        $validated = $request->validate([
            'action' => ['required', 'in:approve,reject,reimburse'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updates = [
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_notes' => $validated['review_notes'] ?? $expense->review_notes,
        ];

        if ($validated['action'] === 'approve') {
            $updates['status'] = 'approved';
        } elseif ($validated['action'] === 'reject') {
            $updates['status'] = 'rejected';
        } else {
            $updates['status'] = 'reimbursed';
            $updates['reimbursed_at'] = now();
        }

        $expense->update($updates);

        return response()->json([
            'message' => "Expense {$expense->claim_number} marked as {$updates['status']}.",
            'data' => $expense->fresh(['employee:id,name,email', 'reviewer:id,name']),
        ]);
    }

    public function storeHoliday(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'holiday_date' => ['required', 'date'],
            'type' => ['required', 'in:national,regional,company,optional'],
            'location' => ['nullable', 'string', 'max:120'],
            'is_optional' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $date = Carbon::parse($validated['holiday_date']);

        $holiday = HrHoliday::query()->create([
            'organization_id' => $orgId,
            'name' => trim($validated['name']),
            'holiday_date' => $date->toDateString(),
            'year' => (int) $date->year,
            'type' => $validated['type'],
            'location' => $validated['location'] ?? 'All Locations',
            'is_optional' => (bool) ($validated['is_optional'] ?? ($validated['type'] === 'optional')),
            'description' => $validated['description'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'message' => "Holiday '{$holiday->name}' added to the organization calendar.",
            'data' => $holiday,
        ], 201);
    }

    public function deleteHoliday(Request $request, HrHoliday $holiday): JsonResponse
    {
        if ($holiday->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: holiday belongs to another organization.');
        }

        $holiday->delete();

        return response()->json(['message' => 'Holiday removed from calendar.']);
    }

    public function storeInsurance(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $validated = $request->validate([
            'user_id' => ['required', 'uuid'],
            'provider_name' => ['required', 'string', 'max:140'],
            'policy_number' => ['nullable', 'string', 'max:80'],
            'plan_name' => ['required', 'string', 'max:140'],
            'coverage_type' => ['required', 'in:health,life,accidental,family_floater'],
            'sum_insured' => ['required', 'integer', 'min:10000'],
            'employer_premium' => ['nullable', 'integer', 'min:0'],
            'employee_premium' => ['nullable', 'integer', 'min:0'],
            'dependents_json' => ['nullable', 'array'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
            'status' => ['nullable', 'in:pending_enrollment,active,expired,cancelled'],
            'ecard_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        User::query()->where('organization_id', $orgId)->findOrFail($validated['user_id']);

        $insurance = HrEmployeeInsurance::query()->create([
            'organization_id' => $orgId,
            'user_id' => $validated['user_id'],
            'provider_name' => trim($validated['provider_name']),
            'policy_number' => $validated['policy_number'] ?? null,
            'plan_name' => trim($validated['plan_name']),
            'coverage_type' => $validated['coverage_type'],
            'sum_insured' => (int) $validated['sum_insured'],
            'employer_premium' => (int) ($validated['employer_premium'] ?? 0),
            'employee_premium' => (int) ($validated['employee_premium'] ?? 0),
            'dependents_json' => $validated['dependents_json'] ?? [],
            'effective_from' => $validated['effective_from'] ?? now()->toDateString(),
            'effective_to' => $validated['effective_to'] ?? now()->addYear()->toDateString(),
            'status' => $validated['status'] ?? 'active',
            'ecard_url' => $validated['ecard_url'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'managed_by' => $request->user()->id,
        ]);

        return response()->json([
            'message' => "Insurance policy enrolled for employee.",
            'data' => $insurance->load('employee:id,name,email'),
        ], 201);
    }

    public function updateInsurance(Request $request, HrEmployeeInsurance $insurance): JsonResponse
    {
        if ($insurance->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: insurance record belongs to another organization.');
        }

        $validated = $request->validate([
            'policy_number' => ['nullable', 'string', 'max:80'],
            'status' => ['required', 'in:pending_enrollment,active,expired,cancelled'],
            'ecard_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $insurance->update($validated);

        return response()->json([
            'message' => 'Insurance policy updated.',
            'data' => $insurance->fresh('employee:id,name,email'),
        ]);
    }

    /**
     * HR generates a temporary Candidate Portal login password (hashed in DB).
     */
    public function generateCandidatePassword(Request $request, HrCandidate $candidate): JsonResponse
    {
        if ($candidate->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: candidate belongs to another organization.');
        }

        $validated = $request->validate([
            'password' => ['nullable', 'string', 'min:8', 'max:64'],
        ]);

        $plainPassword = ! empty($validated['password'])
            ? (string) $validated['password']
            : ('Aprilo@' . Str::upper(Str::random(4)) . random_int(100, 999));

        $candidate->update([
            'portal_password' => Hash::make($plainPassword),
            'portal_must_change_password' => true,
            'portal_password_generated_at' => now(),
            'portal_reset_token' => null,
            'portal_reset_expires_at' => null,
        ]);

        $orgSlug = Str::slug($request->user()->organization->name);

        return response()->json([
            'message' => "Candidate portal password generated for {$candidate->name}.",
            'data' => [
                'candidate_id' => $candidate->id,
                'candidate_name' => $candidate->name,
                'candidate_email' => $candidate->email,
                'temporary_password' => $plainPassword,
                'portal_url' => url("/org/{$orgSlug}"),
                'subdomain_url' => "https://{$orgSlug}.apriloinfotech.com",
                'must_change_password' => true,
            ],
        ]);
    }
}
