<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HrSpecialRequest;
use App\Models\LeaveRequest;
use App\Models\WfhRequest;
use App\Services\Hr\HrOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeSelfServiceController extends Controller
{
    public function __construct(
        private readonly HrOperationsService $hrService
    ) {}

    public function dashboard(Request $request): View
    {
        $user = $request->user()->load(['organization', 'idCard', 'hrProfile.department', 'hrProfile.manager']);
        $balances = $this->hrService->ensureUserLeaveBalances($user->organization, $user);

        $recentLeaves = LeaveRequest::query()
            ->with('leaveType')
            ->where('user_id', $user->id)
            ->latest()
            ->limit(5)
            ->get();

        $recentWfh = WfhRequest::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(5)
            ->get();

        $recentRequests = HrSpecialRequest::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(5)
            ->get();

        return view('admin.hr.ess-dashboard', compact(
            'user',
            'balances',
            'recentLeaves',
            'recentWfh',
            'recentRequests'
        ));
    }

    public function leaves(Request $request): View
    {
        $user = $request->user()->load('organization');
        $leaveTypes = $this->hrService->ensureDefaultLeaveTypes($user->organization)->where('is_active', true);
        $balances = $this->hrService->ensureUserLeaveBalances($user->organization, $user);

        $myLeaves = LeaveRequest::query()
            ->with(['leaveType', 'approver'])
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $myWfh = WfhRequest::query()
            ->with('approver')
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        return view('admin.hr.ess-leaves', compact('user', 'leaveTypes', 'balances', 'myLeaves', 'myWfh'));
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'leave_type_id' => [
                'required',
                'uuid',
                Rule::exists('hr_leave_types', 'id')->where('organization_id', $user->organization_id),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_half_day' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $isHalfDay = $request->boolean('is_half_day');
        $daysCount = $this->hrService->calculateLeaveDays($validated['start_date'], $validated['end_date'], $isHalfDay);

        LeaveRequest::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'leave_type_id' => $validated['leave_type_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'days_count' => $daysCount,
            'is_half_day' => $isHalfDay,
            'reason' => trim($validated['reason']),
            'status' => 'pending',
            'source_channel' => 'web',
        ]);

        return redirect()
            ->route('admin.ess.leaves')
            ->with('status', 'Leave request submitted for HR approval.');
    }

    public function storeWfh(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        WfhRequest::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'date' => $validated['date'],
            'reason' => trim($validated['reason']),
            'status' => 'pending',
            'source_channel' => 'web',
        ]);

        return redirect()
            ->route('admin.ess.leaves')
            ->with('status', 'Work-From-Home request submitted.');
    }

    public function requests(Request $request): View
    {
        $user = $request->user();
        $categories = HrSpecialRequest::CATEGORIES;
        $myRequests = HrSpecialRequest::query()
            ->with('assignee')
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        return view('admin.hr.ess-requests', compact('user', 'categories', 'myRequests'));
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        $user = $request->user()->load('organization');

        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(HrSpecialRequest::CATEGORIES))],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:3000'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'is_confidential' => ['nullable', 'boolean'],
        ]);

        $isConfidential = $validated['category'] === 'grievance_posh' || $request->boolean('is_confidential');
        $requestNumber = $this->hrService->generateSpecialRequestNumber($user->organization);

        HrSpecialRequest::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'request_number' => $requestNumber,
            'category' => $validated['category'],
            'subject' => trim($validated['subject']),
            'description' => trim($validated['description']),
            'priority' => $validated['priority'],
            'is_confidential' => $isConfidential,
            'status' => 'open',
        ]);

        return redirect()
            ->route('admin.ess.requests')
            ->with('status', "Special request {$requestNumber} submitted to HR.");
    }
}
