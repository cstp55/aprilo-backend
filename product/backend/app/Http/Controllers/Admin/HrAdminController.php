<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HrDepartment;
use App\Models\HrEmployeeProfile;
use App\Models\HrLeaveType;
use App\Models\HrSpecialRequest;
use App\Models\IdCard;
use App\Models\LeaveRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\WfhRequest;
use App\Services\Hr\HrOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HrAdminController extends Controller
{
    public function __construct(
        private readonly HrOperationsService $hrService
    ) {}

    public function dashboard(Request $request, ?string $section = null): View
    {
        $user = $request->user();
        $organization = $user->organization;
        $this->authorizeHrAccess($user);
        $activeSection = $section ?: $request->query('tab', 'overview');

        $scopedManager = $user->isDeptManager() ? $user : null;
        $metrics = $this->hrService->dashboardMetrics($organization, $scopedManager);

        $teamUserIds = $scopedManager
            ? HrEmployeeProfile::query()
                ->where('organization_id', $organization->id)
                ->where('manager_id', $scopedManager->id)
                ->pluck('user_id')
                ->all()
            : null;

        $pendingLeaves = LeaveRequest::query()
            ->with(['user', 'leaveType'])
            ->where('organization_id', $organization->id)
            ->where('status', 'pending')
            ->when($teamUserIds !== null, fn ($q) => $q->whereIn('user_id', $teamUserIds))
            ->latest()
            ->limit(6)
            ->get();

        $pendingWfh = WfhRequest::query()
            ->with('user')
            ->where('organization_id', $organization->id)
            ->where('status', 'pending')
            ->when($teamUserIds !== null, fn ($q) => $q->whereIn('user_id', $teamUserIds))
            ->latest()
            ->limit(6)
            ->get();

        $openSpecialRequests = HrSpecialRequest::query()
            ->with(['user', 'assignee'])
            ->where('organization_id', $organization->id)
            ->whereIn('status', ['open', 'in_review'])
            ->when($teamUserIds !== null, fn ($q) => $q->whereIn('user_id', $teamUserIds)->where('is_confidential', false))
            ->latest()
            ->limit(6)
            ->get();

        $departments = HrDepartment::query()
            ->withCount('profiles')
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get();

        return view('admin.hr.dashboard', compact(
            'organization',
            'activeSection',
            'metrics',
            'pendingLeaves',
            'pendingWfh',
            'openSpecialRequests',
            'departments',
            'scopedManager'
        ));
    }

    public function employees(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $orgId = $user->organization_id;

        $employees = User::query()
            ->with(['idCard', 'hrProfile.department', 'hrProfile.manager', 'roleModel'])
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get();

        $departments = HrDepartment::query()
            ->with('head')
            ->withCount('profiles')
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get();

        $roles = Role::query()
            ->whereIn('slug', ['employee', 'dept_manager', 'hr_admin'])
            ->orderBy('name')
            ->get();

        return view('admin.employees', [
            'employees' => $employees,
            'departments' => $departments,
            'roles' => $roles,
            'searchedEmployee' => null,
            'searchError' => null,
            'validatedEmployee' => null,
        ]);
    }

    public function storeEmployee(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $orgId = $user->organization_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'employee_id' => ['required', 'string', 'max:64', 'unique:users,employee_id'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(['employee', 'dept_manager', 'hr_admin'])],
            'department_id' => ['nullable', 'uuid', Rule::exists('hr_departments', 'id')->where('organization_id', $orgId)],
            'manager_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('organization_id', $orgId)],
            'designation' => ['nullable', 'string', 'max:120'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'work_mode' => ['required', Rule::in(['onsite', 'hybrid', 'remote'])],
            'work_location' => ['nullable', 'string', 'max:120'],
            'joining_date' => ['nullable', 'date'],
        ]);

        $roleModel = Role::query()->where('slug', $validated['role'])->first();

        $newUser = User::create([
            'organization_id' => $orgId,
            'role_id' => $roleModel?->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'employee_id' => strtoupper(trim($validated['employee_id'])),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'status' => 'active',
        ]);

        HrEmployeeProfile::create([
            'organization_id' => $orgId,
            'user_id' => $newUser->id,
            'department_id' => $validated['department_id'] ?? null,
            'manager_id' => $validated['manager_id'] ?? null,
            'designation' => $validated['designation'] ?? null,
            'employment_type' => $validated['employment_type'],
            'work_mode' => $validated['work_mode'],
            'work_location' => $validated['work_location'] ?? null,
            'joining_date' => $validated['joining_date'] ?? now()->toDateString(),
            'employment_status' => 'active',
        ]);

        $this->hrService->ensureUserLeaveBalances($user->organization, $newUser);

        return redirect()
            ->route('admin.employees')
            ->with('status', "Employee {$newUser->name} ({$newUser->employee_id}) added successfully.");
    }

    public function validateEmployee(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $orgId = $user->organization_id;

        $validated = $request->validate([
            'employee_id' => ['required', 'string'],
        ]);

        $employee = User::query()
            ->with(['idCard', 'hrProfile.department', 'hrProfile.manager'])
            ->where('organization_id', $orgId)
            ->where('employee_id', $validated['employee_id'])
            ->first();

        $employees = User::query()
            ->with(['idCard', 'hrProfile.department', 'hrProfile.manager', 'roleModel'])
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get();

        $departments = HrDepartment::query()
            ->with('head')
            ->withCount('profiles')
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get();

        $roles = Role::query()
            ->whereIn('slug', ['employee', 'dept_manager', 'hr_admin'])
            ->orderBy('name')
            ->get();

        return view('admin.employees', [
            'employees' => $employees,
            'departments' => $departments,
            'roles' => $roles,
            'searchedEmployee' => $validated['employee_id'],
            'validatedEmployee' => $employee,
            'searchError' => $employee ? null : 'No employee found with this ID.',
        ]);
    }

    public function updateEmployee(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $this->authorizeHrAccess($actor);
        abort_unless($user->organization_id === $actor->organization_id, 404);

        $orgId = $actor->organization_id;

        $validated = $request->validate([
            'employee_id' => ['nullable', 'string', 'max:64', Rule::unique('users', 'employee_id')->ignore($user->id)],
            'department_id' => ['nullable', 'uuid', Rule::exists('hr_departments', 'id')->where('organization_id', $orgId)],
            'manager_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('organization_id', $orgId)],
            'designation' => ['nullable', 'string', 'max:120'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'work_mode' => ['nullable', Rule::in(['onsite', 'hybrid', 'remote'])],
            'work_location' => ['nullable', 'string', 'max:120'],
            'employment_status' => ['nullable', Rule::in(['active', 'probation', 'notice_period', 'exited', 'suspended'])],
            'teams_user_id' => ['nullable', 'string', 'max:255', Rule::unique('users', 'teams_user_id')->ignore($user->id)],
            'escalation_priority' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $userUpdates = [];
        if (array_key_exists('employee_id', $validated) && $validated['employee_id'] !== null) {
            $userUpdates['employee_id'] = strtoupper(trim($validated['employee_id']));
        }
        if (array_key_exists('teams_user_id', $validated)) {
            $userUpdates['teams_user_id'] = $validated['teams_user_id'];
        }
        if (isset($validated['escalation_priority'])) {
            $userUpdates['escalation_priority'] = $validated['escalation_priority'];
            $userUpdates['escalation_routing_active'] = $request->has('escalation_routing_active');
        }
        if (! empty($userUpdates)) {
            $user->update($userUpdates);
        }

        if ($request->hasAny(['department_id', 'manager_id', 'designation', 'employment_type', 'work_mode', 'work_location', 'employment_status'])) {
            HrEmployeeProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'organization_id' => $orgId,
                    'department_id' => $validated['department_id'] ?? null,
                    'manager_id' => ($validated['manager_id'] ?? null) !== $user->id ? ($validated['manager_id'] ?? null) : null,
                    'designation' => $validated['designation'] ?? null,
                    'employment_type' => $validated['employment_type'] ?? 'full_time',
                    'work_mode' => $validated['work_mode'] ?? 'onsite',
                    'work_location' => $validated['work_location'] ?? null,
                    'employment_status' => $validated['employment_status'] ?? 'active',
                ]
            );
        }

        return redirect()
            ->route('admin.employees')
            ->with('status', "Employee profile updated for {$user->name}.");
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $this->authorizeHrAccess($actor);
        $orgId = $actor->organization_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('hr_departments', 'name')->where('organization_id', $orgId),
            ],
            'code' => ['nullable', 'string', 'max:32'],
            'head_user_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('organization_id', $orgId)],
        ]);

        HrDepartment::create([
            'organization_id' => $orgId,
            'name' => trim($validated['name']),
            'code' => $validated['code'] ? strtoupper(trim($validated['code'])) : null,
            'head_user_id' => $validated['head_user_id'] ?? null,
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.employees')
            ->with('status', 'Department created successfully.');
    }

    public function deleteDepartment(Request $request, HrDepartment $department): RedirectResponse
    {
        $actor = $request->user();
        $this->authorizeHrAccess($actor);
        abort_unless($department->organization_id === $actor->organization_id, 404);

        $department->delete();

        return redirect()
            ->route('admin.employees')
            ->with('status', 'Department removed.');
    }

    public function leaves(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $org = $user->organization;

        $leaveTypes = $this->hrService->ensureDefaultLeaveTypes($org);
        $statusFilter = $request->query('status');

        $teamUserIds = $user->isDeptManager()
            ? HrEmployeeProfile::query()
                ->where('organization_id', $org->id)
                ->where('manager_id', $user->id)
                ->pluck('user_id')
                ->all()
            : null;

        $leaves = LeaveRequest::query()
            ->with(['user.hrProfile.department', 'approver', 'leaveType'])
            ->where('organization_id', $org->id)
            ->when($teamUserIds !== null, fn ($q) => $q->whereIn('user_id', $teamUserIds))
            ->when($statusFilter && in_array($statusFilter, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $statusFilter))
            ->latest()
            ->get();

        return view('admin.leaves', compact('leaves', 'leaveTypes', 'statusFilter'));
    }

    public function storeLeaveType(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $orgId = $user->organization_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('hr_leave_types', 'code')->where('organization_id', $orgId),
            ],
            'annual_quota' => ['required', 'numeric', 'min:0', 'max:365'],
            'is_paid' => ['nullable', 'boolean'],
        ]);

        HrLeaveType::create([
            'organization_id' => $orgId,
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'annual_quota' => (float) $validated['annual_quota'],
            'is_paid' => $request->boolean('is_paid', true),
            'requires_document' => $request->boolean('requires_document', false),
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.leaves')
            ->with('status', 'Leave policy type added.');
    }

    public function updateLeave(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        abort_unless($leave->organization_id === $user->organization_id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'pending'])],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->hrService->applyLeaveDecision(
            $leave,
            $validated['status'],
            $user,
            $validated['rejection_reason'] ?? null
        );

        return redirect()
            ->route('admin.leaves')
            ->with('status', 'Leave request updated.');
    }

    public function wfh(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $orgId = $user->organization_id;
        $statusFilter = $request->query('status');

        $teamUserIds = $user->isDeptManager()
            ? HrEmployeeProfile::query()
                ->where('organization_id', $orgId)
                ->where('manager_id', $user->id)
                ->pluck('user_id')
                ->all()
            : null;

        $wfhRequests = WfhRequest::query()
            ->with(['user.hrProfile.department', 'approver'])
            ->where('organization_id', $orgId)
            ->when($teamUserIds !== null, fn ($q) => $q->whereIn('user_id', $teamUserIds))
            ->when($statusFilter && in_array($statusFilter, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $statusFilter))
            ->latest()
            ->get();

        return view('admin.wfh', compact('wfhRequests', 'statusFilter'));
    }

    public function updateWfh(Request $request, WfhRequest $wfh): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        abort_unless($wfh->organization_id === $user->organization_id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'pending'])],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $wfh->update([
            'status' => $validated['status'],
            'approved_by' => $user->id,
            'reviewed_at' => now(),
            'rejection_reason' => $validated['status'] === 'rejected' ? ($validated['rejection_reason'] ?? null) : null,
        ]);

        return redirect()
            ->route('admin.wfh')
            ->with('status', 'WFH request updated.');
    }

    public function specialRequests(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $orgId = $user->organization_id;

        $statusFilter = $request->query('status');
        $categoryFilter = $request->query('category');

        $teamUserIds = $user->isDeptManager()
            ? HrEmployeeProfile::query()
                ->where('organization_id', $orgId)
                ->where('manager_id', $user->id)
                ->pluck('user_id')
                ->all()
            : null;

        $specialRequests = HrSpecialRequest::query()
            ->with(['user.hrProfile.department', 'assignee'])
            ->where('organization_id', $orgId)
            ->when($teamUserIds !== null, fn ($q) => $q->whereIn('user_id', $teamUserIds)->where('is_confidential', false))
            ->when($statusFilter && array_key_exists($statusFilter, HrSpecialRequest::STATUSES), fn ($q) => $q->where('status', $statusFilter))
            ->when($categoryFilter && array_key_exists($categoryFilter, HrSpecialRequest::CATEGORIES), fn ($q) => $q->where('category', $categoryFilter))
            ->latest()
            ->get();

        $categories = HrSpecialRequest::CATEGORIES;
        $statuses = HrSpecialRequest::STATUSES;

        return view('admin.hr.requests', compact(
            'specialRequests',
            'categories',
            'statuses',
            'statusFilter',
            'categoryFilter'
        ));
    }

    public function updateSpecialRequest(Request $request, HrSpecialRequest $specialRequest): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        abort_unless($specialRequest->organization_id === $user->organization_id, 404);

        if ($user->isDeptManager() && $specialRequest->is_confidential) {
            abort(403, 'Confidential HR requests can only be handled by HR Administrators.');
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(HrSpecialRequest::STATUSES))],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $isTerminal = in_array($validated['status'], ['approved', 'rejected', 'completed'], true);

        $specialRequest->update([
            'status' => $validated['status'],
            'assigned_to' => $specialRequest->assigned_to ?? $user->id,
            'resolution_notes' => $validated['resolution_notes'] ?? $specialRequest->resolution_notes,
            'resolved_at' => $isTerminal ? now() : null,
        ]);

        return redirect()
            ->route('admin.hr.requests')
            ->with('status', "Request {$specialRequest->request_number} updated.");
    }

    public function idcards(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        $orgId = $user->organization_id;

        $idcards = IdCard::query()
            ->with('user.hrProfile.department')
            ->where('organization_id', $orgId)
            ->latest()
            ->get();

        $usersWithoutCard = User::query()
            ->where('organization_id', $orgId)
            ->whereDoesntHave('idCard')
            ->orderBy('name')
            ->get();

        return view('admin.idcards', compact('idcards', 'usersWithoutCard'));
    }

    public function storeIdCard(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);

        $validated = $request->validate([
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')->where('organization_id', $user->organization_id)],
            'card_number' => ['required', 'string', 'unique:id_cards,card_number'],
            'issue_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after:issue_date'],
        ]);

        IdCard::create([
            'organization_id' => $user->organization_id,
            'user_id' => $validated['user_id'],
            'card_number' => strtoupper(trim($validated['card_number'])),
            'issue_date' => $validated['issue_date'],
            'expiry_date' => $validated['expiry_date'],
            'status' => 'active',
        ]);

        return redirect()
            ->route('admin.idcards')
            ->with('status', 'ID card issued successfully.');
    }

    public function updateIdCard(Request $request, IdCard $idcard): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHrAccess($user);
        abort_unless($idcard->organization_id === $user->organization_id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended', 'expired'])],
        ]);

        $idcard->update(['status' => $validated['status']]);

        return redirect()
            ->route('admin.idcards')
            ->with('status', 'ID card status updated.');
    }

    private function authorizeHrAccess(?User $user): void
    {
        abort_unless($user !== null, 401);

        if ($user->isSuperAdmin()) {
            return;
        }

        if ($user->role_slug === 'owner') {
            $hasHr = $user->organization?->hasActiveProductCategory('hr')
                || $user->organization?->hasActiveProductCategory('aprilo-hr')
                || $user->organization?->hasActiveProductCategory('ai_support');
            abort_unless($hasHr, 403, 'Aprilo HR subscription is required to access HR Operations.');

            return;
        }

        abort_unless(
            $user->isHrAdmin()
            || $user->isDeptManager()
            || $user->hasAnyPermission([
                'hr.dashboard.view',
                'employee.leaves.manage',
                'employee.wfh.manage',
                'employee.validate',
                'employee.idcards.manage',
                'hr.requests.manage',
                'hr.departments.manage',
            ]),
            403,
            'You do not have permission to access HR Operations.'
        );
    }
}
