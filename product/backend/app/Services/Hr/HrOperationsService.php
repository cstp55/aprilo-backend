<?php

namespace App\Services\Hr;

use App\Models\HrDepartment;
use App\Models\HrEmployeeProfile;
use App\Models\HrLeaveBalance;
use App\Models\HrLeaveType;
use App\Models\HrSpecialRequest;
use App\Models\IdCard;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\User;
use App\Models\WfhRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class HrOperationsService
{
    /**
     * Ensure every HR-enabled organization has standard default leave types.
     *
     * @return Collection<int, HrLeaveType>
     */
    public function ensureDefaultLeaveTypes(Organization $organization): Collection
    {
        $existing = HrLeaveType::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get();

        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $defaults = [
            ['name' => 'Casual Leave', 'code' => 'CL', 'annual_quota' => 12.0, 'is_paid' => true, 'requires_document' => false],
            ['name' => 'Sick Leave', 'code' => 'SL', 'annual_quota' => 10.0, 'is_paid' => true, 'requires_document' => true],
            ['name' => 'Earned Leave', 'code' => 'EL', 'annual_quota' => 15.0, 'is_paid' => true, 'requires_document' => false],
            ['name' => 'Loss of Pay', 'code' => 'LOP', 'annual_quota' => 30.0, 'is_paid' => false, 'requires_document' => false],
        ];

        foreach ($defaults as $item) {
            HrLeaveType::firstOrCreate(
                ['organization_id' => $organization->id, 'code' => $item['code']],
                array_merge($item, ['is_active' => true])
            );
        }

        return HrLeaveType::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get();
    }

    /**
     * Ensure an employee has leave balance rows for all active leave types in the given year.
     *
     * @return Collection<int, HrLeaveBalance>
     */
    public function ensureUserLeaveBalances(Organization $organization, User $user, ?int $year = null): Collection
    {
        $year = $year ?? (int) now()->year;
        $leaveTypes = $this->ensureDefaultLeaveTypes($organization)->where('is_active', true);

        foreach ($leaveTypes as $leaveType) {
            HrLeaveBalance::firstOrCreate(
                [
                    'user_id' => $user->id,
                    'leave_type_id' => $leaveType->id,
                    'year' => $year,
                ],
                [
                    'organization_id' => $organization->id,
                    'allocated_days' => $leaveType->annual_quota,
                    'used_days' => 0.0,
                ]
            );
        }

        return HrLeaveBalance::query()
            ->with('leaveType')
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->where('year', $year)
            ->get();
    }

    public const MAX_LEAVE_RANGE_DAYS = 45;

    public function calculateLeaveDays(string $startDate, string $endDate, bool $isHalfDay = false): float
    {
        if ($isHalfDay) {
            return 0.5;
        }

        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        return (float) max(1, $start->diffInDays($end) + 1);
    }

    /**
     * Compute pending leave days per leave_type_id for a user in a given year.
     *
     * @return array<string, float>
     */
    public function pendingLeaveDaysByType(string $organizationId, string $userId, ?int $year = null): array
    {
        $year = $year ?? (int) now()->year;

        $pending = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->whereYear('start_date', $year)
            ->get(['leave_type_id', 'start_date', 'end_date', 'days_count', 'is_half_day']);

        $byType = [];
        foreach ($pending as $req) {
            if (! $req->leave_type_id) {
                continue;
            }
            $days = (float) ($req->days_count ?: $this->calculateLeaveDays(
                (string) $req->start_date,
                (string) $req->end_date,
                (bool) $req->is_half_day
            ));
            $byType[$req->leave_type_id] = round(($byType[$req->leave_type_id] ?? 0.0) + $days, 1);
        }

        return $byType;
    }

    /**
     * Validate a leave request against the 1–45 day range rule and the employee's available balance.
     *
     * @return array{days_count: float, is_half_day: bool, remaining_before: float, error: ?string}
     */
    public function validateLeaveRequest(
        Organization $organization,
        User $user,
        string $leaveTypeId,
        string $startDate,
        string $endDate,
        bool $isHalfDay = false
    ): array {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if ($end->lt($start)) {
            return [
                'days_count' => 0.0,
                'is_half_day' => false,
                'remaining_before' => 0.0,
                'error' => 'End date must be on or after start date.',
            ];
        }

        $calendarDays = (int) ($start->diffInDays($end) + 1);
        if ($isHalfDay && $calendarDays > 1) {
            return [
                'days_count' => (float) $calendarDays,
                'is_half_day' => true,
                'remaining_before' => 0.0,
                'error' => 'Half-day leave can only be applied for a single date.',
            ];
        }

        if ($calendarDays > self::MAX_LEAVE_RANGE_DAYS) {
            return [
                'days_count' => (float) $calendarDays,
                'is_half_day' => false,
                'remaining_before' => 0.0,
                'error' => 'Leave can be applied for 1 to ' . self::MAX_LEAVE_RANGE_DAYS . " days at a time (selected: {$calendarDays} days).",
            ];
        }

        $daysCount = $isHalfDay ? 0.5 : (float) $calendarDays;
        $year = (int) $start->year;

        $balances = $this->ensureUserLeaveBalances($organization, $user, $year);
        $balance = $balances->firstWhere('leave_type_id', $leaveTypeId);
        $leaveType = $balance?->leaveType ?? HrLeaveType::query()
            ->where('organization_id', $organization->id)
            ->find($leaveTypeId);

        if (! $leaveType) {
            return [
                'days_count' => $daysCount,
                'is_half_day' => $isHalfDay,
                'remaining_before' => 0.0,
                'error' => 'Please select a valid leave type.',
            ];
        }

        $allocated = (float) ($balance?->allocated_days ?? $leaveType->annual_quota ?? 0);
        $used = (float) ($balance?->used_days ?? 0);
        $pendingByType = $this->pendingLeaveDaysByType($organization->id, $user->id, $year);
        $pending = (float) ($pendingByType[$leaveTypeId] ?? 0.0);
        $available = max(0.0, round($allocated - $used - $pending, 1));

        if ($daysCount > $available) {
            return [
                'days_count' => $daysCount,
                'is_half_day' => $isHalfDay,
                'remaining_before' => $available,
                'error' => "Insufficient {$leaveType->name} balance. Requested {$daysCount} day(s), but only {$available} day(s) are available.",
            ];
        }

        return [
            'days_count' => $daysCount,
            'is_half_day' => $isHalfDay,
            'remaining_before' => $available,
            'error' => null,
        ];
    }

    public function applyLeaveDecision(
        LeaveRequest $leave,
        string $newStatus,
        User $approver,
        ?string $rejectionReason = null
    ): void {
        $previousStatus = $leave->status;
        $days = (float) ($leave->days_count ?: $this->calculateLeaveDays(
            (string) $leave->start_date,
            (string) $leave->end_date,
            (bool) $leave->is_half_day
        ));

        $leave->update([
            'status' => $newStatus,
            'approved_by' => $approver->id,
            'reviewed_at' => now(),
            'rejection_reason' => $newStatus === 'rejected' ? $rejectionReason : null,
        ]);

        if (! $leave->leave_type_id) {
            return;
        }

        $year = Carbon::parse($leave->start_date)->year;
        $balance = HrLeaveBalance::firstOrCreate(
            [
                'user_id' => $leave->user_id,
                'leave_type_id' => $leave->leave_type_id,
                'year' => $year,
            ],
            [
                'organization_id' => $leave->organization_id,
                'allocated_days' => (float) ($leave->leaveType?->annual_quota ?? 12.0),
                'used_days' => 0.0,
            ]
        );

        if ($previousStatus !== 'approved' && $newStatus === 'approved') {
            $balance->update([
                'used_days' => round((float) $balance->used_days + $days, 1),
            ]);
        } elseif ($previousStatus === 'approved' && $newStatus !== 'approved') {
            $balance->update([
                'used_days' => max(0.0, round((float) $balance->used_days - $days, 1)),
            ]);
        }
    }

    public function generateSpecialRequestNumber(Organization $organization): string
    {
        $year = now()->format('Y');
        $count = HrSpecialRequest::query()
            ->where('organization_id', $organization->id)
            ->count() + 1;

        do {
            $number = sprintf('HRR-%s-%04d', $year, $count);
            $exists = HrSpecialRequest::query()->where('request_number', $number)->exists();
            $count++;
        } while ($exists);

        return $number;
    }

    public function dashboardMetrics(Organization $organization, ?User $scopedManager = null): array
    {
        $today = now()->toDateString();

        $employeeQuery = User::query()->where('organization_id', $organization->id);
        $leaveQuery = LeaveRequest::query()->where('organization_id', $organization->id);
        $wfhQuery = WfhRequest::query()->where('organization_id', $organization->id);
        $specialQuery = HrSpecialRequest::query()->where('organization_id', $organization->id);

        if ($scopedManager) {
            $teamUserIds = HrEmployeeProfile::query()
                ->where('organization_id', $organization->id)
                ->where('manager_id', $scopedManager->id)
                ->pluck('user_id')
                ->all();

            $employeeQuery->whereIn('id', $teamUserIds);
            $leaveQuery->whereIn('user_id', $teamUserIds);
            $wfhQuery->whereIn('user_id', $teamUserIds);
            $specialQuery->whereIn('user_id', $teamUserIds)->where('is_confidential', false);
        }

        return [
            'total_employees' => (clone $employeeQuery)->count(),
            'active_employees' => (clone $employeeQuery)->where('status', 'active')->count(),
            'departments_count' => HrDepartment::query()->where('organization_id', $organization->id)->where('is_active', true)->count(),
            'pending_leaves' => (clone $leaveQuery)->where('status', 'pending')->count(),
            'on_leave_today' => (clone $leaveQuery)
                ->where('status', 'approved')
                ->whereDate('start_date', '<=', $today)
                ->whereDate('end_date', '>=', $today)
                ->count(),
            'pending_wfh' => (clone $wfhQuery)->where('status', 'pending')->count(),
            'wfh_today' => (clone $wfhQuery)->where('status', 'approved')->whereDate('date', $today)->count(),
            'open_special_requests' => (clone $specialQuery)->whereIn('status', ['open', 'in_review'])->count(),
            'active_id_cards' => IdCard::query()->where('organization_id', $organization->id)->where('status', 'active')->count(),
        ];
    }
}
