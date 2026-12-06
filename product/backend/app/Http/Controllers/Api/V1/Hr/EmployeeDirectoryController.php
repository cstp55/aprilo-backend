<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrDepartment;
use App\Models\HrEmployeeProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Big-Data Ready Employee Directory API (scales to 5,000+ employees).
 * - Server-side pagination (`per_page` up to 100)
 * - Multi-facet filtering (department, work_mode, employment_status, search)
 * - Real SQL GROUP BY aggregations for workforce charts (never loads 5k rows into memory)
 */
class EmployeeDirectoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $search = trim((string) $request->query('search', ''));
        $departmentId = trim((string) $request->query('department_id', ''));
        $workMode = trim((string) $request->query('work_mode', ''));
        $status = trim((string) $request->query('employment_status', ''));
        $perPage = max(10, min(100, (int) $request->query('per_page', 20)));

        $query = HrEmployeeProfile::query()
            ->with(['user:id,name,email,role,status', 'department:id,name,code', 'manager:id,name'])
            ->where('organization_id', $orgId);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('designation', 'like', "%{$search}%")
                    ->orWhere('work_location', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search): void {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($departmentId !== '' && $departmentId !== 'all') {
            $query->where('department_id', $departmentId);
        }

        if ($workMode !== '' && $workMode !== 'all') {
            $query->where('work_mode', $workMode);
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('employment_status', $status);
        }

        $paginated = $query->orderByDesc('joining_date')->paginate($perPage);

        // Real SQL aggregations (O(1) memory even for 5,000+ employees)
        $byDepartment = DB::table('hr_employee_profiles as ep')
            ->leftJoin('hr_departments as d', 'ep.department_id', '=', 'd.id')
            ->where('ep.organization_id', $orgId)
            ->selectRaw("COALESCE(d.name, 'Unassigned') as label, ep.department_id, COUNT(*) as count")
            ->groupBy('ep.department_id', 'd.name')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        $byWorkMode = DB::table('hr_employee_profiles')
            ->where('organization_id', $orgId)
            ->selectRaw("COALESCE(work_mode, 'hybrid') as label, COUNT(*) as count")
            ->groupBy('work_mode')
            ->get();

        $byStatus = DB::table('hr_employee_profiles')
            ->where('organization_id', $orgId)
            ->selectRaw("COALESCE(employment_status, 'active') as label, COUNT(*) as count")
            ->groupBy('employment_status')
            ->get();

        $totalEmployees = (int) $byStatus->sum('count');
        $activeEmployees = (int) ($byStatus->firstWhere('label', 'active')->count ?? 0);

        $departments = HrDepartment::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $rows = collect($paginated->items())->map(fn (HrEmployeeProfile $p) => [
            'id' => $p->id,
            'user_id' => $p->user_id,
            'name' => $p->user?->name ?? 'Unknown',
            'email' => $p->user?->email ?? '',
            'role' => $p->user?->role ?? 'employee',
            'designation' => $p->designation ?? 'Team Member',
            'department_id' => $p->department_id,
            'department' => $p->department?->name ?? 'Unassigned',
            'manager_name' => $p->manager?->name ?? null,
            'employment_type' => $p->employment_type ?? 'full_time',
            'work_mode' => $p->work_mode ?? 'hybrid',
            'work_location' => $p->work_location ?? 'Not set',
            'joining_date' => $p->joining_date?->toDateString(),
            'employment_status' => $p->employment_status ?? 'active',
        ])->all();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'departments' => $departments,
            'analytics' => [
                'total' => $totalEmployees,
                'active' => $activeEmployees,
                'by_department' => $byDepartment,
                'by_work_mode' => $byWorkMode,
                'by_status' => $byStatus,
            ],
        ]);
    }
}
