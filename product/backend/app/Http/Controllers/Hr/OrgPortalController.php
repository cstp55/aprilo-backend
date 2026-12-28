<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrApplication;
use App\Models\HrAsset;
use App\Models\HrAssetEvent;
use App\Models\HrCandidate;
use App\Models\HrEmployeeInsurance;
use App\Models\HrExpenseClaim;
use App\Models\HrHoliday;
use App\Models\HrInterview;
use App\Models\HrJobPosting;
use App\Models\HrLeaveBalance;
use App\Models\HrLeaveType;
use App\Models\HrOffer;
use App\Models\HrOnboardingAgreement;
use App\Models\HrOrganizationSetting;
use App\Models\HrPayslip;
use App\Models\HrSpecialRequest;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\User;
use App\Models\WfhRequest;
use App\Services\Hr\HrOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Unified Organization-Scoped Employee & Candidate Portal.
 * Resolves the single canonical Organization by slug via either:
 *   - Subdomain: https://{orgSlug}.apriloinfotech.com
 *   - Path:      /org/{orgSlug} or /portal/{orgSlug}
 * Never duplicates Organization records across Aprilo products.
 */
class OrgPortalController extends Controller
{
    public function __construct(
        private readonly HrOperationsService $hrOps
    ) {}
    private function resolveOrganization(string $orgSlug): Organization
    {
        $target = strtolower(trim($orgSlug));
        $org = Organization::query()
            ->get()
            ->first(fn (Organization $o) => strtolower($o->id) === $target
                || Str::slug($o->name) === $target
                || $o->subdomain === $target);

        abort_unless($org !== null, 404, 'Organization portal not found.');

        return $org;
    }

    private function slugFor(Organization $organization): string
    {
        return Str::slug($organization->name);
    }

    private function brandingFor(Organization $organization): array
    {
        $settings = HrOrganizationSetting::query()
            ->where('organization_id', $organization->id)
            ->first();

        return [
            'display_name' => $settings?->company_display_name ?: $organization->name,
            'tagline' => $settings?->company_tagline ?: 'Employee & Candidate Self-Service Portal',
            'logo_url' => $settings?->logo_path ? asset('storage/' . ltrim($settings->logo_path, '/')) : asset('logo.png'),
            'primary_color' => $settings?->primary_color ?: '#059669',
            'secondary_color' => $settings?->secondary_color ?: '#0f172a',
        ];
    }

    public function entry(Request $request, string $orgSlug): View|RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();

        if ($user && $user->organization_id === $organization->id) {
            return redirect()->route('org.portal.app', ['orgSlug' => $this->slugFor($organization)]);
        }

        $branding = $this->brandingFor($organization);
        $openJobs = HrJobPosting::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'published')
            ->latest()
            ->limit(8)
            ->get(['id', 'title', 'location', 'work_mode', 'experience_range']);

        $trackedApplication = null;
        $trackQuery = trim((string) $request->query('track', ''));
        if ($trackQuery !== '') {
            $trackedApplication = HrApplication::query()
                ->with(['jobPosting:id,title', 'candidate:id,name,email'])
                ->where('organization_id', $organization->id)
                ->where(function ($q) use ($trackQuery): void {
                    $q->where('tracking_token', $trackQuery)
                        ->orWhereHas('candidate', fn ($cq) => $cq->where('email', strtolower($trackQuery)));
                })
                ->latest()
                ->first();
        }

        return view('hr.org-portal', [
            'mode' => 'login',
            'organization' => $organization,
            'orgSlug' => $this->slugFor($organization),
            'branding' => $branding,
            'openJobs' => $openJobs,
            'trackedApplication' => $trackedApplication,
            'trackQuery' => $trackQuery,
        ]);
    }

    public function login(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);

        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('organization_id', $organization->id)
            ->where('email', strtolower(trim($validated['email'])))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => "Invalid credentials for {$organization->name}. Verify your organization email and password."]);
        }

        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();

        return redirect()->route('org.portal.app', ['orgSlug' => $this->slugFor($organization)]);
    }

    public function logout(Request $request, string $orgSlug): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('org.portal.entry', ['orgSlug' => $orgSlug]);
    }

    public function app(Request $request, string $orgSlug): View|RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();

        if (! $user || $user->organization_id !== $organization->id) {
            return redirect()->route('org.portal.entry', ['orgSlug' => $this->slugFor($organization)]);
        }

        $orgId = $organization->id;
        $branding = $this->brandingFor($organization);
        $section = (string) $request->query('section', 'overview');

        $leaveTypes = $this->hrOps->ensureDefaultLeaveTypes($organization)->where('is_active', true)->values();
        $leaveBalances = $this->hrOps->ensureUserLeaveBalances($organization, $user, (int) now()->year);
        $pendingByType = $this->hrOps->pendingLeaveDaysByType($orgId, $user->id, (int) now()->year);

        $leaveBalanceMap = $leaveTypes->mapWithKeys(function (HrLeaveType $lt) use ($leaveBalances, $pendingByType): array {
            $bal = $leaveBalances->firstWhere('leave_type_id', $lt->id);
            $allocated = (float) ($bal?->allocated_days ?? $lt->annual_quota ?? 0);
            $used = (float) ($bal?->used_days ?? 0);
            $pending = (float) ($pendingByType[$lt->id] ?? 0);

            return [
                $lt->id => [
                    'name' => $lt->name,
                    'code' => $lt->code,
                    'allocated' => $allocated,
                    'used' => $used,
                    'pending' => $pending,
                    'available' => max(0.0, round($allocated - $used - $pending, 1)),
                ],
            ];
        })->all();

        $leaves = LeaveRequest::query()
            ->with('leaveType:id,name')
            ->where('organization_id', $orgId)
            ->where('user_id', $user->id)
            ->latest()
            ->limit(25)
            ->get();

        $wfhRequests = WfhRequest::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $user->id)
            ->latest()
            ->limit(25)
            ->get();

        $specialRequests = HrSpecialRequest::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $user->id)
            ->latest()
            ->limit(25)
            ->get();

        $expenses = HrExpenseClaim::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $user->id)
            ->latest()
            ->limit(30)
            ->get();

        $assignedAssets = HrAsset::query()
            ->where('organization_id', $orgId)
            ->where('assigned_to_user_id', $user->id)
            ->orderByDesc('assigned_at')
            ->get();

        $agreements = HrOnboardingAgreement::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $insurances = HrEmployeeInsurance::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $holidays = HrHoliday::query()
            ->where('organization_id', $orgId)
            ->where('year', (int) now()->year)
            ->orderBy('holiday_date')
            ->get();

        $payslips = HrPayslip::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $user->id)
            ->where('status', 'released')
            ->orderByDesc('pay_year')
            ->orderByDesc('pay_month')
            ->get();

        $taxSummary = [
            'ytd_gross' => (int) $payslips->where('pay_year', (int) now()->year)->sum('gross_pay'),
            'ytd_tds' => (int) $payslips->where('pay_year', (int) now()->year)->sum('tds_tax'),
            'ytd_pf' => (int) $payslips->where('pay_year', (int) now()->year)->sum('pf_deduction'),
            'ytd_net' => (int) $payslips->where('pay_year', (int) now()->year)->sum('net_pay'),
            'regime' => $payslips->first()?->tax_regime ?: 'new',
        ];

        return view('hr.org-portal', [
            'mode' => 'employee',
            'section' => $section,
            'organization' => $organization,
            'orgSlug' => $this->slugFor($organization),
            'branding' => $branding,
            'employee' => $user,
            'leaveTypes' => $leaveTypes,
            'leaveBalances' => $leaveBalances,
            'leaveBalanceMap' => $leaveBalanceMap,
            'leaves' => $leaves,
            'wfhRequests' => $wfhRequests,
            'specialRequests' => $specialRequests,
            'expenses' => $expenses,
            'assignedAssets' => $assignedAssets,
            'agreements' => $agreements,
            'insurances' => $insurances,
            'holidays' => $holidays,
            'payslips' => $payslips,
            'taxSummary' => $taxSummary,
        ]);
    }

    public function storeLeave(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();
        abort_unless($user && $user->organization_id === $organization->id, 403);

        $validated = $request->validate([
            'leave_type_id' => [
                'required',
                'uuid',
                Rule::exists('hr_leave_types', 'id')->where('organization_id', $organization->id),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_half_day' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $check = $this->hrOps->validateLeaveRequest(
            $organization,
            $user,
            $validated['leave_type_id'],
            $validated['start_date'],
            $validated['end_date'],
            $request->boolean('is_half_day')
        );

        if ($check['error'] !== null) {
            return redirect()
                ->route('org.portal.app', ['orgSlug' => $this->slugFor($organization), 'section' => 'leaves'])
                ->withInput()
                ->withErrors(['start_date' => $check['error']]);
        }

        LeaveRequest::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'leave_type_id' => $validated['leave_type_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'days_count' => $check['days_count'],
            'is_half_day' => $check['is_half_day'],
            'reason' => trim($validated['reason']),
            'status' => 'pending',
            'source_channel' => 'portal',
        ]);

        return redirect()
            ->route('org.portal.app', ['orgSlug' => $this->slugFor($organization), 'section' => 'leaves'])
            ->with('status', "Leave request submitted for {$check['days_count']} day(s) — pending HR / Manager approval.");
    }

    public function storeWfh(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();
        abort_unless($user && $user->organization_id === $organization->id, 403);

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        WfhRequest::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'date' => $validated['date'],
            'reason' => trim($validated['reason']),
            'status' => 'pending',
        ]);

        return redirect()
            ->route('org.portal.app', ['orgSlug' => $this->slugFor($organization), 'section' => 'leaves'])
            ->with('status', 'Work-from-home request submitted.');
    }

    public function storeRequest(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();
        abort_unless($user && $user->organization_id === $organization->id, 403);

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:60'],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:1500'],
        ]);

        HrSpecialRequest::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'category' => $validated['category'],
            'subject' => trim($validated['subject']),
            'description' => trim($validated['description']),
            'status' => 'open',
        ]);

        return redirect()
            ->route('org.portal.app', ['orgSlug' => $this->slugFor($organization), 'section' => 'requests'])
            ->with('status', 'HR request submitted.');
    }

    public function storeExpense(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();
        abort_unless($user && $user->organization_id === $organization->id, 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:travel,meals,equipment,medical,software,client_entertainment,other'],
            'expense_date' => ['required', 'date'],
            'amount' => ['required', 'integer', 'min:1'],
            'receipt_reference' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $seq = HrExpenseClaim::query()->where('organization_id', $organization->id)->count() + 1001;

        HrExpenseClaim::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'claim_number' => 'EXP-' . $seq,
            'title' => trim($validated['title']),
            'category' => $validated['category'],
            'expense_date' => $validated['expense_date'],
            'amount' => (int) $validated['amount'],
            'receipt_reference' => $validated['receipt_reference'] ?? null,
            'description' => $validated['description'] ?? null,
            'status' => 'pending',
        ]);

        return redirect()
            ->route('org.portal.app', ['orgSlug' => $this->slugFor($organization), 'section' => 'requests'])
            ->with('status', 'Expense claim submitted for HR approval.');
    }

    public function acknowledgeAsset(Request $request, string $orgSlug, HrAsset $asset): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();

        abort_unless(
            $user
            && $user->organization_id === $organization->id
            && $asset->organization_id === $organization->id
            && $asset->assigned_to_user_id === $user->id,
            403
        );

        DB::transaction(function () use ($asset, $user): void {
            $asset->update(['employee_acknowledged' => true]);

            HrAssetEvent::query()->create([
                'organization_id' => $asset->organization_id,
                'asset_id' => $asset->id,
                'actor_user_id' => $user->id,
                'employee_user_id' => $user->id,
                'event_type' => 'acknowledged',
                'from_status' => $asset->status,
                'to_status' => $asset->status,
                'notes' => "{$user->name} acknowledged receipt of {$asset->asset_code} via Employee Portal.",
            ]);
        });

        return redirect()
            ->route('org.portal.app', ['orgSlug' => $this->slugFor($organization), 'section' => 'assets'])
            ->with('status', "Receipt acknowledged for {$asset->asset_code} ({$asset->name}).");
    }

    public function printPayslip(Request $request, string $orgSlug, HrPayslip $payslip): View
    {
        $organization = $this->resolveOrganization($orgSlug);
        $user = $request->user();

        abort_unless(
            $user
            && $user->organization_id === $organization->id
            && $payslip->organization_id === $organization->id
            && ($payslip->user_id === $user->id || $user->isHrAdmin() || $user->role_slug === 'owner'),
            403
        );

        if ($payslip->user_id === $user->id && $payslip->status !== 'released' && ! $user->isHrAdmin() && $user->role_slug !== 'owner') {
            abort(403, 'Payslip has not been released yet.');
        }

        return view('hr.print-payslip', [
            'organization' => $organization,
            'branding' => $this->brandingFor($organization),
            'payslip' => $payslip->load(['employee', 'approver']),
        ]);
    }

    // =========================================================================
    // CANDIDATE PORTAL AUTHENTICATION, PASSWORD RESET & SELF-SERVICE WORKSPACE
    // =========================================================================

    public function candidateLogin(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);

        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($validated['email']));
        $candidate = HrCandidate::query()
            ->where('organization_id', $organization->id)
            ->where(function ($q) use ($email): void {
                $q->where('normalized_email', $email)
                    ->orWhereRaw('LOWER(email) = ?', [$email]);
            })
            ->whereNotNull('portal_password')
            ->latest()
            ->first();

        if (! $candidate || ! Hash::check($validated['password'], $candidate->portal_password)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['candidate_email' => "Invalid candidate credentials for {$organization->name}. Ask HR to generate your portal password or reset it below."]);
        }

        $candidate->update(['portal_last_login_at' => now()]);

        $request->session()->put('candidate_portal_id', $candidate->id);
        $request->session()->put('candidate_portal_org_id', $organization->id);
        $request->session()->regenerate();

        return redirect()->route('org.portal.candidate.app', ['orgSlug' => $this->slugFor($organization)]);
    }

    public function candidateLogout(Request $request, string $orgSlug): RedirectResponse
    {
        $request->session()->forget(['candidate_portal_id', 'candidate_portal_org_id']);

        return redirect()->route('org.portal.entry', ['orgSlug' => $orgSlug]);
    }

    public function candidateApp(Request $request, string $orgSlug): View|RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $candidateId = $request->session()->get('candidate_portal_id');
        $sessionOrgId = $request->session()->get('candidate_portal_org_id');

        if (! $candidateId || $sessionOrgId !== $organization->id) {
            return redirect()->route('org.portal.entry', ['orgSlug' => $this->slugFor($organization)]);
        }

        $candidate = HrCandidate::query()
            ->where('organization_id', $organization->id)
            ->find($candidateId);

        if (! $candidate) {
            $request->session()->forget(['candidate_portal_id', 'candidate_portal_org_id']);

            return redirect()->route('org.portal.entry', ['orgSlug' => $this->slugFor($organization)]);
        }

        $applications = HrApplication::query()
            ->with(['jobPosting:id,title,location,work_mode'])
            ->where('organization_id', $organization->id)
            ->where('candidate_id', $candidate->id)
            ->latest()
            ->get();

        $appIds = $applications->pluck('id')->all();

        $interviews = ! empty($appIds)
            ? HrInterview::query()
                ->where('organization_id', $organization->id)
                ->whereIn('application_id', $appIds)
                ->orderByDesc('scheduled_at')
                ->get()
            : collect();

        $offers = ! empty($appIds)
            ? HrOffer::query()
                ->where('organization_id', $organization->id)
                ->whereIn('application_id', $appIds)
                ->latest()
                ->get()
            : collect();

        return view('hr.org-portal', [
            'mode' => 'candidate',
            'organization' => $organization,
            'orgSlug' => $this->slugFor($organization),
            'branding' => $this->brandingFor($organization),
            'candidate' => $candidate,
            'applications' => $applications,
            'interviews' => $interviews,
            'offers' => $offers,
        ]);
    }

    public function candidateUpdatePassword(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);
        $candidateId = $request->session()->get('candidate_portal_id');
        $sessionOrgId = $request->session()->get('candidate_portal_org_id');

        abort_unless($candidateId && $sessionOrgId === $organization->id, 403);

        $candidate = HrCandidate::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($candidateId);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:64', 'confirmed'],
        ]);

        if (! $candidate->portal_password || ! Hash::check($validated['current_password'], $candidate->portal_password)) {
            return back()->withErrors(['current_password' => 'Current password does not match.']);
        }

        $candidate->update([
            'portal_password' => Hash::make($validated['new_password']),
            'portal_must_change_password' => false,
            'portal_reset_token' => null,
            'portal_reset_expires_at' => null,
        ]);

        return redirect()
            ->route('org.portal.candidate.app', ['orgSlug' => $this->slugFor($organization)])
            ->with('status', 'Your Candidate Portal password has been updated.');
    }

    public function candidateForgotPassword(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);

        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));
        $candidate = HrCandidate::query()
            ->where('organization_id', $organization->id)
            ->where(function ($q) use ($email): void {
                $q->where('normalized_email', $email)
                    ->orWhereRaw('LOWER(email) = ?', [$email]);
            })
            ->latest()
            ->first();

        if (! $candidate) {
            return back()->with('status', 'If your email is registered as a candidate, a password reset link has been generated.');
        }

        $plainToken = Str::random(48);
        $candidate->update([
            'portal_reset_token' => hash('sha256', $plainToken),
            'portal_reset_expires_at' => now()->addHour(),
        ]);

        $resetUrl = route('org.portal.candidate.reset.form', [
            'orgSlug' => $this->slugFor($organization),
            'token' => $plainToken,
        ]);

        return back()
            ->with('status', 'Password reset link generated (valid for 60 minutes).')
            ->with('candidate_reset_link', $resetUrl);
    }

    public function candidateShowResetForm(Request $request, string $orgSlug, string $token): View
    {
        $organization = $this->resolveOrganization($orgSlug);
        $hashed = hash('sha256', $token);

        $candidate = HrCandidate::query()
            ->where('organization_id', $organization->id)
            ->where('portal_reset_token', $hashed)
            ->where('portal_reset_expires_at', '>', now())
            ->first();

        return view('hr.org-portal', [
            'mode' => 'candidate_reset',
            'organization' => $organization,
            'orgSlug' => $this->slugFor($organization),
            'branding' => $this->brandingFor($organization),
            'resetToken' => $token,
            'resetValid' => $candidate !== null,
            'resetEmail' => $candidate?->email,
        ]);
    }

    public function candidateResetPassword(Request $request, string $orgSlug): RedirectResponse
    {
        $organization = $this->resolveOrganization($orgSlug);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:64', 'confirmed'],
        ]);

        $hashed = hash('sha256', $validated['token']);
        $candidate = HrCandidate::query()
            ->where('organization_id', $organization->id)
            ->where('portal_reset_token', $hashed)
            ->where('portal_reset_expires_at', '>', now())
            ->first();

        if (! $candidate) {
            return back()->withErrors(['token' => 'Reset link is invalid or has expired. Request a new reset link.']);
        }

        $candidate->update([
            'portal_password' => Hash::make($validated['new_password']),
            'portal_must_change_password' => false,
            'portal_reset_token' => null,
            'portal_reset_expires_at' => null,
        ]);

        return redirect()
            ->route('org.portal.entry', ['orgSlug' => $this->slugFor($organization)])
            ->with('status', 'Password reset complete. Sign in to the Candidate Portal with your new password.');
    }
}
