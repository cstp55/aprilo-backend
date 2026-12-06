<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrEmployeeLiability;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Workforce, Asset & Liability Resource Intelligence API.
 * Computes real year-by-year historical trends from actual DB records
 * (zero fabricated demo metrics).
 */
class ResourceIntelligenceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $currentYear = (int) now()->year;
        $years = range($currentYear - 4, $currentYear);

        // 1. Year-by-year Workforce Growth (hires vs exits from hr_employee_profiles)
        $hiresByYear = DB::table('hr_employee_profiles')
            ->where('organization_id', $orgId)
            ->whereNotNull('joining_date')
            ->selectRaw('YEAR(joining_date) as yr, COUNT(*) as cnt')
            ->groupBy('yr')
            ->pluck('cnt', 'yr')
            ->all();

        $exitsByYear = DB::table('hr_employee_profiles')
            ->where('organization_id', $orgId)
            ->whereNotNull('exit_date')
            ->selectRaw('YEAR(exit_date) as yr, COUNT(*) as cnt')
            ->groupBy('yr')
            ->pluck('cnt', 'yr')
            ->all();

        $baseBeforeWindow = DB::table('hr_employee_profiles')
            ->where('organization_id', $orgId)
            ->whereNotNull('joining_date')
            ->whereRaw('YEAR(joining_date) < ?', [$years[0]])
            ->count()
            - DB::table('hr_employee_profiles')
                ->where('organization_id', $orgId)
                ->whereNotNull('exit_date')
                ->whereRaw('YEAR(exit_date) < ?', [$years[0]])
                ->count();

        $runningHeadcount = max(0, $baseBeforeWindow);
        $workforceYearly = [];
        foreach ($years as $yr) {
            $hired = (int) ($hiresByYear[$yr] ?? 0);
            $exited = (int) ($exitsByYear[$yr] ?? 0);
            $runningHeadcount = max(0, $runningHeadcount + $hired - $exited);
            $workforceYearly[] = [
                'year' => $yr,
                'hired' => $hired,
                'exited' => $exited,
                'headcount' => $runningHeadcount,
            ];
        }

        // 2. Year-by-year Asset Acquisition Value vs Employee Recoverables
        $assetsByYear = DB::table('hr_assets')
            ->where('organization_id', $orgId)
            ->whereNotNull('purchase_date')
            ->selectRaw('YEAR(purchase_date) as yr, COUNT(*) as cnt, COALESCE(SUM(current_book_value), 0) as book_value')
            ->groupBy('yr')
            ->get()
            ->keyBy('yr');

        $recoverablesByYear = DB::table('hr_employee_liabilities')
            ->where('organization_id', $orgId)
            ->selectRaw('YEAR(created_at) as yr, COALESCE(SUM(outstanding_amount), 0) as outstanding')
            ->groupBy('yr')
            ->pluck('outstanding', 'yr')
            ->all();

        $resourceYearly = [];
        $cumBookValue = 0;
        foreach ($years as $yr) {
            $cumBookValue += (int) ($assetsByYear[$yr]->book_value ?? 0);
            $resourceYearly[] = [
                'year' => $yr,
                'assets_added' => (int) ($assetsByYear[$yr]->cnt ?? 0),
                'asset_book_value' => $cumBookValue,
                'recoverables_outstanding' => (int) ($recoverablesByYear[$yr] ?? 0),
            ];
        }

        // 3. Current Totals & Operational Exposure
        $totalEmployees = DB::table('hr_employee_profiles')->where('organization_id', $orgId)->count();
        $totalAssets = DB::table('hr_assets')->where('organization_id', $orgId)->count();
        $assetBookValue = (int) DB::table('hr_assets')->where('organization_id', $orgId)->sum('current_book_value');
        $outstandingRecoverables = (int) DB::table('hr_employee_liabilities')
            ->where('organization_id', $orgId)
            ->whereIn('status', ['active', 'partially_recovered'])
            ->sum('outstanding_amount');
        $pendingPoExposure = (int) DB::table('hr_purchase_orders')
            ->where('organization_id', $orgId)
            ->whereNotIn('status', ['completed', 'rejected'])
            ->sum('total_amount');

        $liabilities = HrEmployeeLiability::query()
            ->with(['employee:id,name,email', 'asset:id,asset_code,name'])
            ->where('organization_id', $orgId)
            ->latest()
            ->limit(50)
            ->get();

        $employees = User::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'email']);

        return response()->json([
            'kpis' => [
                'current_employees' => $totalEmployees,
                'registered_assets' => $totalAssets,
                'asset_book_value' => $assetBookValue,
                'outstanding_recoverables' => $outstandingRecoverables,
                'pending_po_exposure' => $pendingPoExposure,
            ],
            'workforce_yearly' => $workforceYearly,
            'resource_yearly' => $resourceYearly,
            'liabilities' => $liabilities,
            'employees' => $employees,
        ]);
    }

    public function storeLiability(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $validated = $request->validate([
            'user_id' => ['required', 'uuid'],
            'liability_type' => ['required', 'in:salary_advance,employee_loan,unreturned_asset,expense_advance,notice_recovery'],
            'original_amount' => ['required', 'integer', 'min:1'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        User::query()->where('organization_id', $orgId)->findOrFail($validated['user_id']);

        $seq = HrEmployeeLiability::query()->where('organization_id', $orgId)->count() + 1001;

        $liability = HrEmployeeLiability::query()->create([
            'organization_id' => $orgId,
            'user_id' => $validated['user_id'],
            'liability_type' => $validated['liability_type'],
            'reference_code' => 'REC-' . $seq,
            'original_amount' => (int) $validated['original_amount'],
            'recovered_amount' => 0,
            'outstanding_amount' => (int) $validated['original_amount'],
            'due_date' => $validated['due_date'] ?? null,
            'status' => 'active',
            'notes' => $validated['notes'] ?? null,
            'approved_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $liability->load('employee:id,name,email')], 201);
    }

    public function recordRecovery(Request $request, HrEmployeeLiability $liability): JsonResponse
    {
        if ($liability->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: liability record belongs to another organization.');
        }

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        $newRecovered = min($liability->original_amount, $liability->recovered_amount + (int) $validated['amount']);
        $newOutstanding = max(0, $liability->original_amount - $newRecovered);

        $liability->update([
            'recovered_amount' => $newRecovered,
            'outstanding_amount' => $newOutstanding,
            'status' => $newOutstanding === 0 ? 'settled' : 'partially_recovered',
        ]);

        return response()->json(['data' => $liability->fresh('employee:id,name,email')]);
    }
}
