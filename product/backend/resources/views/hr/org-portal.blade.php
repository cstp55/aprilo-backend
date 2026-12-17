<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $branding['display_name'] }} — Employee &amp; Candidate Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --brand: {{ $branding['primary_color'] }};
            --ink: #0f172a;
            --muted: #475569;
            --bg: #f8fafc;
            --card: #ffffff;
            --border: #e2e8f0;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Inter', sans-serif; background: var(--bg); color: var(--ink); }
        h1, h2, h3 { font-family: 'Outfit', sans-serif; margin: 0; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            padding: 9px 15px; border-radius: 9px; border: 1px solid #cbd5e1; background: #fff;
            color: var(--ink); font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none;
        }
        .btn-primary { background: var(--brand); border-color: var(--brand); color: #fff; }
        .btn-sm { padding: 6px 11px; font-size: 12px; }
        .input, .select, textarea {
            width: 100%; padding: 9px 12px; border-radius: 9px; border: 1px solid #cbd5e1;
            font-size: 13.5px; font-family: inherit; background: #fff; color: var(--ink);
        }
        .card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 18px 20px; }
        .pill { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: capitalize; }
        .pill-ok { background: #ecfdf5; color: #047857; }
        .pill-warn { background: #fffbeb; color: #b45309; }
        .pill-bad { background: #fef2f2; color: #b91c1c; }
        .pill-info { background: #eff6ff; color: #1d4ed8; }
        .notice { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 11px 14px; border-radius: 10px; font-size: 13px; margin-bottom: 16px; }
        .err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 11px 14px; border-radius: 10px; font-size: 13px; margin-bottom: 16px; }

        /* Login Split Layout */
        .login-wrap { max-width: 1040px; margin: 36px auto; padding: 0 18px; display: grid; grid-template-columns: 1.05fr 1fr; gap: 22px; }
        @media (max-width: 860px) { .login-wrap { grid-template-columns: 1fr; } }
        .brand-head { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
        .brand-head img { width: 42px; height: 42px; border-radius: 10px; object-fit: contain; border: 1px solid var(--border); background: #fff; padding: 4px; }
        .form-stack { display: flex; flex-direction: column; gap: 12px; margin-top: 14px; }
        label { display: flex; flex-direction: column; gap: 5px; font-size: 12.5px; font-weight: 600; color: #334155; }

        /* Employee Workspace Shell */
        .portal-shell { display: grid; grid-template-columns: 250px 1fr; min-height: 100vh; }
        @media (max-width: 900px) { .portal-shell { grid-template-columns: 1fr; } }
        .portal-aside { background: #fff; border-right: 1px solid var(--border); padding: 18px 14px; display: flex; flex-direction: column; justify-content: space-between; }
        .portal-nav { display: flex; flex-direction: column; gap: 4px; margin-top: 16px; }
        .portal-nav a {
            padding: 9px 12px; border-radius: 9px; font-size: 13px; font-weight: 600; color: var(--muted);
            text-decoration: none; display: flex; justify-content: space-between; align-items: center;
        }
        .portal-nav a.active { background: #ecfdf5; color: #047857; }
        .portal-nav a:hover:not(.active) { background: #f1f5f9; color: var(--ink); }
        .portal-main { padding: 24px 28px; max-width: 1180px; width: 100%; }
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-top: 16px; }
        .kpi-val { font-family: 'Outfit', sans-serif; font-size: 24px; font-weight: 700; margin-top: 4px; font-variant-numeric: tabular-nums; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; margin-top: 16px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 10px; }
        th { text-align: left; padding: 9px 10px; background: #f8fafc; border-bottom: 1px solid var(--border); font-size: 11.5px; color: var(--muted); }
        td { padding: 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    </style>
</head>
<body>
@if ($mode === 'login')
    <div class="login-wrap">
        <!-- Employee Sign-In -->
        <div class="card">
            <div class="brand-head">
                <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['display_name'] }}">
                <div>
                    <h1 style="font-size: 21px;">{{ $branding['display_name'] }}</h1>
                    <div style="font-size: 12.5px; color: var(--muted);">{{ $branding['tagline'] }}</div>
                </div>
            </div>
            <div style="font-size: 12px; color: var(--muted); margin-bottom: 10px;">
                Workspace URL: <code>{{ $orgSlug }}.apriloinfotech.com</code> · <code>/org/{{ $orgSlug }}</code>
            </div>

            @if ($errors->any())
                <div class="err">{{ $errors->first() }}</div>
            @endif

            <h2 style="font-size: 17px; margin-top: 10px;">Employee Portal Sign In</h2>
            <p style="font-size: 12.5px; color: var(--muted); margin: 4px 0 0;">
                Access leave balances, apply for leave/WFH, track extra expenses, acknowledge assigned assets, view holidays, insurance, agreements, and payslips.
            </p>
            <form method="POST" action="{{ route('org.portal.login', ['orgSlug' => $orgSlug]) }}" class="form-stack">
                @csrf
                <label>
                    Work Email
                    <input class="input" type="email" name="email" value="{{ old('email') }}" required placeholder="you@company.com">
                </label>
                <label>
                    Password
                    <input class="input" type="password" name="password" required placeholder="••••••••">
                </label>
                <button type="submit" class="btn btn-primary">Sign In to Employee Portal</button>
            </form>
        </div>

        <!-- Candidate Portal Sign-In & Password Reset -->
        <div class="card">
            <h2 style="font-size: 18px;">Candidate Portal Sign In</h2>
            <p style="font-size: 12.5px; color: var(--muted); margin: 4px 0 12px;">
                Sign in with the email and password generated by {{ $branding['display_name'] }} HR to view your interview schedule, offers, and update your password.
            </p>

            @if (session('status'))
                <div class="notice">
                    {{ session('status') }}
                    @if (session('candidate_reset_link'))
                        <div style="margin-top: 6px;">
                            <a href="{{ session('candidate_reset_link') }}" style="color: #047857; font-weight: 700;">Open Password Reset Link →</a>
                        </div>
                    @endif
                </div>
            @endif
            @if ($errors->has('candidate_email'))
                <div class="err">{{ $errors->first('candidate_email') }}</div>
            @endif

            <form method="POST" action="{{ route('org.portal.candidate.login', ['orgSlug' => $orgSlug]) }}" class="form-stack" style="margin-top: 0;">
                @csrf
                <label>
                    Candidate Email
                    <input class="input" type="email" name="email" value="{{ old('email') }}" required placeholder="candidate@email.com">
                </label>
                <label>
                    Password (Provided by HR or Updated by You)
                    <input class="input" type="password" name="password" required placeholder="••••••••">
                </label>
                <button type="submit" class="btn btn-primary">Sign In as Candidate</button>
            </form>

            <details style="margin-top: 14px; border-top: 1px solid var(--border); padding-top: 12px;">
                <summary style="cursor: pointer; font-size: 12.5px; font-weight: 600; color: var(--brand);">Forgot or Reset Candidate Password?</summary>
                <form method="POST" action="{{ route('org.portal.candidate.forgot-password', ['orgSlug' => $orgSlug]) }}" class="form-stack" style="margin-top: 10px;">
                    @csrf
                    <label>
                        Registered Candidate Email
                        <div style="display: flex; gap: 8px;">
                            <input class="input" type="email" name="email" required placeholder="candidate@email.com">
                            <button type="submit" class="btn btn-sm">Send Reset Link</button>
                        </div>
                    </label>
                </form>
            </details>

            <h3 style="font-size: 14.5px; margin-top: 18px;">Open Roles ({{ $openJobs->count() }})</h3>
            @if ($openJobs->isEmpty())
                <p style="font-size: 12.5px; color: var(--muted);">No public roles open right now.</p>
            @else
                <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 10px;">
                    @foreach ($openJobs as $job)
                        <div style="border: 1px solid var(--border); border-radius: 10px; padding: 10px 12px; display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                            <div>
                                <div style="font-weight: 700; font-size: 13.5px;">{{ $job->title }}</div>
                                <div style="font-size: 11.5px; color: var(--muted);">{{ $job->location ?: 'Flexible' }} · {{ $job->experience_range ?: 'All levels' }}</div>
                            </div>
                            <a href="{{ url('/careers/' . $orgSlug) }}" class="btn btn-sm">Apply</a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@elseif ($mode === 'candidate_reset')
    <div style="max-width: 480px; margin: 48px auto; padding: 0 18px;">
        <div class="card">
            <div class="brand-head">
                <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['display_name'] }}">
                <div>
                    <h1 style="font-size: 20px;">Reset Candidate Password</h1>
                    <div style="font-size: 12.5px; color: var(--muted);">{{ $branding['display_name'] }}</div>
                </div>
            </div>
            @if ($errors->any())
                <div class="err">{{ $errors->first() }}</div>
            @endif
            @if ($resetValid)
                <p style="font-size: 13px; color: var(--muted);">Set a new password for <strong>{{ $resetEmail }}</strong>.</p>
                <form method="POST" action="{{ route('org.portal.candidate.reset.submit', ['orgSlug' => $orgSlug]) }}" class="form-stack">
                    @csrf
                    <input type="hidden" name="token" value="{{ $resetToken }}">
                    <label>New Password (min 8 characters) <input class="input" type="password" name="new_password" required minlength="8"></label>
                    <label>Confirm New Password <input class="input" type="password" name="new_password_confirmation" required minlength="8"></label>
                    <button type="submit" class="btn btn-primary">Reset Password</button>
                </form>
            @else
                <div class="err">This password reset link is invalid or expired.</div>
                <a class="btn" href="{{ route('org.portal.entry', ['orgSlug' => $orgSlug]) }}">Back to Portal Sign In</a>
            @endif
        </div>
    </div>
@elseif ($mode === 'candidate')
    <div class="portal-shell">
        <aside class="portal-aside">
            <div>
                <div class="brand-head" style="margin-bottom: 6px;">
                    <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['display_name'] }}">
                    <div>
                        <div style="font-family: 'Outfit', sans-serif; font-weight: 700; font-size: 15px;">{{ $branding['display_name'] }}</div>
                        <div style="font-size: 11.5px; color: var(--muted);">{{ $candidate->name }}</div>
                    </div>
                </div>
                <div style="padding: 8px 10px; border-radius: 9px; background: #eff6ff; color: #1d4ed8; font-size: 11.5px; font-weight: 700; margin-top: 10px;">
                    Candidate Self-Service
                </div>
                <div style="margin-top: 14px; font-size: 12px; color: var(--muted); line-height: 1.5;">
                    <div><strong>Email:</strong> {{ $candidate->email }}</div>
                    <div><strong>Stage:</strong> {{ ucfirst(str_replace('_', ' ', $candidate->stage ?? 'applied')) }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('org.portal.candidate.logout', ['orgSlug' => $orgSlug]) }}">
                @csrf
                <button type="submit" class="btn" style="width: 100%;">Sign Out</button>
            </form>
        </aside>

        <main class="portal-main">
            @if (session('status'))
                <div class="notice">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="err">{{ $errors->first() }}</div>
            @endif
            @if ($candidate->portal_must_change_password)
                <div class="err" style="background: #fffbeb; border-color: #fde68a; color: #92400e;">
                    <strong>Security notice:</strong> You signed in with a temporary password generated by HR. Please update your password below.
                </div>
            @endif

            <h1 style="font-size: 24px;">Welcome, {{ $candidate->name }}</h1>
            <p style="font-size: 13px; color: var(--muted); margin: 4px 0 0;">
                Track your applications, scheduled interviews, and offers with {{ $branding['display_name'] }}.
            </p>

            <div class="kpi-grid">
                <div class="card"><div style="font-size: 12px; color: var(--muted);">Active Applications</div><div class="kpi-val">{{ $applications->count() }}</div></div>
                <div class="card"><div style="font-size: 12px; color: var(--muted);">Scheduled Interviews</div><div class="kpi-val">{{ $interviews->count() }}</div></div>
                <div class="card"><div style="font-size: 12px; color: var(--muted);">Offers Issued</div><div class="kpi-val">{{ $offers->count() }}</div></div>
            </div>

            <div class="card" style="margin-top: 16px;">
                <h3 style="font-size: 15px;">My Applications</h3>
                <table>
                    <thead><tr><th>Role</th><th>Location</th><th>Stage</th><th>Applied</th></tr></thead>
                    <tbody>
                    @forelse ($applications as $app)
                        <tr>
                            <td><strong>{{ $app->jobPosting?->title ?? 'Role' }}</strong></td>
                            <td>{{ $app->jobPosting?->location ?: 'Flexible' }}</td>
                            <td><span class="pill pill-info">{{ str_replace('_', ' ', $app->stage) }}</span></td>
                            <td>{{ $app->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="color: var(--muted);">No applications linked yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="grid-2">
                <div class="card">
                    <h3 style="font-size: 15px;">Scheduled Interviews</h3>
                    @forelse ($interviews as $iv)
                        <div style="padding: 9px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px;">
                            <strong>{{ $iv->round_name }}</strong> ({{ $iv->mode }})<br>
                            <span style="color: var(--muted);">{{ $iv->scheduled_at?->format('D, d M Y · H:i') }}</span>
                            @if ($iv->meeting_link)
                                <div style="margin-top: 4px;"><a href="{{ $iv->meeting_link }}" target="_blank" style="color: var(--brand); font-weight: 600;">Join Interview Link →</a></div>
                            @endif
                        </div>
                    @empty
                        <p style="font-size: 13px; color: var(--muted); margin-top: 8px;">No interviews scheduled yet.</p>
                    @endforelse
                </div>

                <div class="card">
                    <h3 style="font-size: 15px;">Update Portal Password</h3>
                    <form method="POST" action="{{ route('org.portal.candidate.update-password', ['orgSlug' => $orgSlug]) }}" class="form-stack">
                        @csrf
                        <label>Current Password <input class="input" type="password" name="current_password" required></label>
                        <label>New Password (min 8 characters) <input class="input" type="password" name="new_password" required minlength="8"></label>
                        <label>Confirm New Password <input class="input" type="password" name="new_password_confirmation" required minlength="8"></label>
                        <button type="submit" class="btn btn-primary">Update Password</button>
                    </form>
                </div>
            </div>
        </main>
    </div>
@else
    <div class="portal-shell">
        <aside class="portal-aside">
            <div>
                <div class="brand-head" style="margin-bottom: 6px;">
                    <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['display_name'] }}">
                    <div>
                        <div style="font-family: 'Outfit', sans-serif; font-weight: 700; font-size: 15px;">{{ $branding['display_name'] }}</div>
                        <div style="font-size: 11.5px; color: var(--muted);">{{ $employee->name }}</div>
                    </div>
                </div>
                <nav class="portal-nav">
                    <a class="{{ $section === 'overview' ? 'active' : '' }}" href="{{ route('org.portal.app', ['orgSlug' => $orgSlug, 'section' => 'overview']) }}">Overview</a>
                    <a class="{{ $section === 'leaves' ? 'active' : '' }}" href="{{ route('org.portal.app', ['orgSlug' => $orgSlug, 'section' => 'leaves']) }}">Leaves &amp; WFH <span>{{ $leaveBalances->sum('remaining_days') }}d</span></a>
                    <a class="{{ $section === 'requests' ? 'active' : '' }}" href="{{ route('org.portal.app', ['orgSlug' => $orgSlug, 'section' => 'requests']) }}">Requests &amp; Expenses <span>{{ $expenses->where('status', 'pending')->count() }}</span></a>
                    <a class="{{ $section === 'assets' ? 'active' : '' }}" href="{{ route('org.portal.app', ['orgSlug' => $orgSlug, 'section' => 'assets']) }}">Assigned Assets <span>{{ $assignedAssets->count() }}</span></a>
                    <a class="{{ $section === 'benefits' ? 'active' : '' }}" href="{{ route('org.portal.app', ['orgSlug' => $orgSlug, 'section' => 'benefits']) }}">Agreements &amp; Insurance <span>{{ $insurances->count() }}</span></a>
                    <a class="{{ $section === 'holidays' ? 'active' : '' }}" href="{{ route('org.portal.app', ['orgSlug' => $orgSlug, 'section' => 'holidays']) }}">Holiday List <span>{{ $holidays->count() }}</span></a>
                    <a class="{{ $section === 'payslips' ? 'active' : '' }}" href="{{ route('org.portal.app', ['orgSlug' => $orgSlug, 'section' => 'payslips']) }}">Payslips &amp; Tax <span>{{ $payslips->count() }}</span></a>
                </nav>
            </div>
            <form method="POST" action="{{ route('org.portal.logout', ['orgSlug' => $orgSlug]) }}">
                @csrf
                <button type="submit" class="btn" style="width: 100%;">Sign Out</button>
            </form>
        </aside>

        <main class="portal-main">
            @if (session('status'))
                <div class="notice">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="err">{{ $errors->first() }}</div>
            @endif

            @if ($section === 'overview')
                <h1 style="font-size: 24px;">Welcome, {{ $employee->name }}</h1>
                <p style="font-size: 13px; color: var(--muted); margin: 4px 0 0;">
                    {{ $branding['display_name'] }} Employee Self-Service · {{ $employee->email }}
                </p>

                <div class="kpi-grid">
                    <div class="card">
                        <div style="font-size: 12px; color: var(--muted);">Available Leave Balance</div>
                        <div class="kpi-val">{{ $leaveBalances->sum('remaining_days') }} days</div>
                    </div>
                    <div class="card">
                        <div style="font-size: 12px; color: var(--muted);">Assigned Assets</div>
                        <div class="kpi-val">{{ $assignedAssets->count() }}</div>
                    </div>
                    <div class="card">
                        <div style="font-size: 12px; color: var(--muted);">Released Payslips</div>
                        <div class="kpi-val">{{ $payslips->count() }}</div>
                    </div>
                    <div class="card">
                        <div style="font-size: 12px; color: var(--muted);">Upcoming Holidays ({{ now()->year }})</div>
                        <div class="kpi-val">{{ $holidays->filter(fn ($h) => $h->holiday_date->isFuture() || $h->holiday_date->isToday())->count() }}</div>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="card">
                        <h3 style="font-size: 15px;">Latest Released Payslip</h3>
                        @if ($payslips->first())
                            @php $latest = $payslips->first(); @endphp
                            <p style="font-size: 13px; color: var(--muted); margin: 8px 0;">
                                {{ $latest->payslip_number }} ({{ sprintf('%02d/%04d', $latest->pay_month, $latest->pay_year) }})
                            </p>
                            <div class="kpi-val" style="color: #059669;">₹{{ number_format($latest->net_pay) }}</div>
                            <a class="btn btn-sm" style="margin-top: 10px;" target="_blank" href="{{ route('org.portal.payslips.print', ['orgSlug' => $orgSlug, 'payslip' => $latest->id]) }}">Print / Download Payslip</a>
                        @else
                            <p style="font-size: 13px; color: var(--muted); margin-top: 8px;">No released payslips yet.</p>
                        @endif
                    </div>
                    <div class="card">
                        <h3 style="font-size: 15px;">Next Organization Holidays</h3>
                        @forelse ($holidays->filter(fn ($h) => $h->holiday_date->isFuture() || $h->holiday_date->isToday())->take(4) as $h)
                            <div style="display: flex; justify-content: space-between; padding: 7px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px;">
                                <strong>{{ $h->name }}</strong>
                                <span style="color: var(--muted);">{{ $h->holiday_date->format('D, d M Y') }}</span>
                            </div>
                        @empty
                            <p style="font-size: 13px; color: var(--muted); margin-top: 8px;">No upcoming holidays scheduled yet.</p>
                        @endforelse
                    </div>
                </div>

            @elseif ($section === 'leaves')
                <h1 style="font-size: 22px;">Leaves &amp; WFH</h1>
                <div class="kpi-grid">
                    @forelse ($leaveBalances as $bal)
                        <div class="card">
                            <div style="font-size: 12px; color: var(--muted);">{{ $bal->leaveType?->name ?? 'Leave' }}</div>
                            <div class="kpi-val">{{ $bal->remaining_days }} / {{ $bal->allocated_days }}d</div>
                            <div style="font-size: 11.5px; color: var(--muted);">Used: {{ $bal->used_days }}d</div>
                        </div>
                    @empty
                        <div class="card"><div style="font-size: 13px; color: var(--muted);">Leave balances will appear once allocated by HR.</div></div>
                    @endforelse
                </div>
                <div class="grid-2">
                    <div class="card">
                        <h3 style="font-size: 15px;">Apply for Leave</h3>
                        <form method="POST" action="{{ route('org.portal.leaves.store', ['orgSlug' => $orgSlug]) }}" class="form-stack">
                            @csrf
                            <label>Leave Type
                                <select class="select" name="leave_type_id">
                                    <option value="">General Leave</option>
                                    @foreach ($leaveTypes as $lt)
                                        <option value="{{ $lt->id }}">{{ $lt->name }} ({{ $lt->annual_quota }}d/yr)</option>
                                    @endforeach
                                </select>
                            </label>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <label>Start Date <input class="input" type="date" name="start_date" required></label>
                                <label>End Date <input class="input" type="date" name="end_date" required></label>
                            </div>
                            <label>Reason <textarea name="reason" rows="2" required></textarea></label>
                            <button type="submit" class="btn btn-primary">Submit Leave Request</button>
                        </form>
                    </div>
                    <div class="card">
                        <h3 style="font-size: 15px;">Request Work From Home</h3>
                        <form method="POST" action="{{ route('org.portal.wfh.store', ['orgSlug' => $orgSlug]) }}" class="form-stack">
                            @csrf
                            <label>Date <input class="input" type="date" name="date" required></label>
                            <label>Reason <textarea name="reason" rows="2" required></textarea></label>
                            <button type="submit" class="btn btn-primary">Submit WFH Request</button>
                        </form>
                    </div>
                </div>
                <div class="card" style="margin-top: 16px;">
                    <h3 style="font-size: 15px;">My Leave History</h3>
                    <table>
                        <thead><tr><th>Period</th><th>Type</th><th>Reason</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse ($leaves as $lv)
                            <tr>
                                <td>{{ $lv->start_date }} → {{ $lv->end_date }}</td>
                                <td>{{ $lv->leaveType?->name ?? 'General' }}</td>
                                <td>{{ $lv->reason }}</td>
                                <td><span class="pill {{ $lv->status === 'approved' ? 'pill-ok' : ($lv->status === 'rejected' ? 'pill-bad' : 'pill-warn') }}">{{ $lv->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="color: var(--muted);">No leave requests submitted yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

            @elseif ($section === 'requests')
                <h1 style="font-size: 22px;">HR Requests &amp; Extra Expenses</h1>
                <div class="grid-2">
                    <div class="card">
                        <h3 style="font-size: 15px;">Submit Extra Expense Claim</h3>
                        <form method="POST" action="{{ route('org.portal.expenses.store', ['orgSlug' => $orgSlug]) }}" class="form-stack">
                            @csrf
                            <label>Expense Title <input class="input" name="title" required placeholder="e.g., Client visit flight / Home Wi-Fi"></label>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <label>Category
                                    <select class="select" name="category">
                                        <option value="travel">Travel</option>
                                        <option value="meals">Meals</option>
                                        <option value="equipment">Equipment</option>
                                        <option value="medical">Medical</option>
                                        <option value="software">Software</option>
                                        <option value="other">Other</option>
                                    </select>
                                </label>
                                <label>Amount (₹) <input class="input" type="number" min="1" name="amount" required></label>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <label>Expense Date <input class="input" type="date" name="expense_date" required value="{{ now()->toDateString() }}"></label>
                                <label>Receipt / Invoice Ref <input class="input" name="receipt_reference" placeholder="INV-2026-09"></label>
                            </div>
                            <label>Notes <textarea name="description" rows="2"></textarea></label>
                            <button type="submit" class="btn btn-primary">Submit Expense Claim</button>
                        </form>
                    </div>
                    <div class="card">
                        <h3 style="font-size: 15px;">Submit HR Special Request</h3>
                        <form method="POST" action="{{ route('org.portal.requests.store', ['orgSlug' => $orgSlug]) }}" class="form-stack">
                            @csrf
                            <label>Category
                                <select class="select" name="category">
                                    <option value="letter">Employment / Address Proof Letter</option>
                                    <option value="payroll">Payroll / Tax Query</option>
                                    <option value="it_access">IT / Asset Support</option>
                                    <option value="general">General HR Helpdesk</option>
                                </select>
                            </label>
                            <label>Subject <input class="input" name="subject" required></label>
                            <label>Details <textarea name="description" rows="3" required></textarea></label>
                            <button type="submit" class="btn btn-primary">Submit Request</button>
                        </form>
                    </div>
                </div>
                <div class="card" style="margin-top: 16px;">
                    <h3 style="font-size: 15px;">My Expense Claims</h3>
                    <table>
                        <thead><tr><th>Claim #</th><th>Title</th><th>Category</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse ($expenses as $ex)
                            <tr>
                                <td><code>{{ $ex->claim_number }}</code></td>
                                <td>{{ $ex->title }}</td>
                                <td>{{ $ex->category }}</td>
                                <td>{{ $ex->expense_date?->format('d M Y') }}</td>
                                <td><strong>₹{{ number_format($ex->amount) }}</strong></td>
                                <td><span class="pill {{ in_array($ex->status, ['approved', 'reimbursed']) ? 'pill-ok' : ($ex->status === 'rejected' ? 'pill-bad' : 'pill-warn') }}">{{ $ex->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" style="color: var(--muted);">No expense claims submitted yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

            @elseif ($section === 'assets')
                <h1 style="font-size: 22px;">My Assigned Company Assets</h1>
                <div class="card" style="margin-top: 14px;">
                    <table>
                        <thead><tr><th>Asset Code</th><th>Item</th><th>Serial #</th><th>Condition</th><th>Acknowledgement</th></tr></thead>
                        <tbody>
                        @forelse ($assignedAssets as $asset)
                            <tr>
                                <td><code>{{ $asset->asset_code }}</code></td>
                                <td><strong>{{ $asset->name }}</strong><div style="font-size: 11.5px; color: var(--muted);">{{ $asset->manufacturer }} {{ $asset->model_name }}</div></td>
                                <td>{{ $asset->serial_number ?: '—' }}</td>
                                <td>{{ $asset->condition }}</td>
                                <td>
                                    @if ($asset->employee_acknowledged)
                                        <span class="pill pill-ok">Acknowledged</span>
                                    @else
                                        <form method="POST" action="{{ route('org.portal.assets.acknowledge', ['orgSlug' => $orgSlug, 'asset' => $asset->id]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">Acknowledge Receipt</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="color: var(--muted);">No company assets are currently assigned to you.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

            @elseif ($section === 'benefits')
                <h1 style="font-size: 22px;">Agreements &amp; Insurance Coverage</h1>
                <div class="card" style="margin-top: 14px;">
                    <h3 style="font-size: 15px;">Insurance Policies</h3>
                    <table>
                        <thead><tr><th>Provider &amp; Plan</th><th>Policy #</th><th>Coverage</th><th>Sum Insured</th><th>Valid Till</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse ($insurances as $ins)
                            <tr>
                                <td><strong>{{ $ins->provider_name }}</strong><div style="font-size: 11.5px; color: var(--muted);">{{ $ins->plan_name }}</div></td>
                                <td><code>{{ $ins->policy_number ?: 'Pending' }}</code></td>
                                <td>{{ str_replace('_', ' ', $ins->coverage_type) }}</td>
                                <td><strong>₹{{ number_format($ins->sum_insured) }}</strong></td>
                                <td>{{ $ins->effective_to?->format('d M Y') ?: '—' }}</td>
                                <td><span class="pill {{ $ins->status === 'active' ? 'pill-ok' : 'pill-warn' }}">{{ str_replace('_', ' ', $ins->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" style="color: var(--muted);">No insurance policies enrolled yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card" style="margin-top: 16px;">
                    <h3 style="font-size: 15px;">Digital Onboarding Agreements</h3>
                    <table>
                        <thead><tr><th>Title</th><th>Status</th><th>Signed At</th><th>Action</th></tr></thead>
                        <tbody>
                        @forelse ($agreements as $ag)
                            <tr>
                                <td><strong>{{ $ag->agreement_title }}</strong></td>
                                <td><span class="pill {{ $ag->status === 'signed' ? 'pill-ok' : 'pill-warn' }}">{{ $ag->status }}</span></td>
                                <td>{{ $ag->signed_at?->format('d M Y H:i') ?: 'Pending' }}</td>
                                <td><a class="btn btn-sm" target="_blank" href="{{ url('/onboarding/sign/' . $ag->sign_token) }}">{{ $ag->status === 'signed' ? 'View' : 'Review & Sign' }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="color: var(--muted);">No agreements issued yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

            @elseif ($section === 'holidays')
                <h1 style="font-size: 22px;">{{ $branding['display_name'] }} — {{ now()->year }} Holiday Calendar</h1>
                <div class="card" style="margin-top: 14px;">
                    <table>
                        <thead><tr><th>Date</th><th>Holiday</th><th>Type</th><th>Location</th></tr></thead>
                        <tbody>
                        @forelse ($holidays as $h)
                            <tr>
                                <td><strong>{{ $h->holiday_date->format('D, d M Y') }}</strong></td>
                                <td>{{ $h->name }}</td>
                                <td><span class="pill {{ $h->is_optional ? 'pill-warn' : 'pill-ok' }}">{{ $h->is_optional ? 'Optional' : $h->type }}</span></td>
                                <td>{{ $h->location ?: 'All Locations' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="color: var(--muted);">No holidays published for {{ now()->year }} yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

            @elseif ($section === 'payslips')
                <h1 style="font-size: 22px;">Payslips &amp; Tax Summary ({{ now()->year }})</h1>
                <div class="kpi-grid">
                    <div class="card"><div style="font-size: 12px; color: var(--muted);">YTD Gross Earnings</div><div class="kpi-val">₹{{ number_format($taxSummary['ytd_gross']) }}</div></div>
                    <div class="card"><div style="font-size: 12px; color: var(--muted);">YTD Income Tax (TDS)</div><div class="kpi-val">₹{{ number_format($taxSummary['ytd_tds']) }}</div></div>
                    <div class="card"><div style="font-size: 12px; color: var(--muted);">YTD Provident Fund</div><div class="kpi-val">₹{{ number_format($taxSummary['ytd_pf']) }}</div></div>
                    <div class="card"><div style="font-size: 12px; color: var(--muted);">Tax Regime</div><div class="kpi-val" style="text-transform: uppercase;">{{ $taxSummary['regime'] }}</div></div>
                </div>
                <div class="card" style="margin-top: 16px;">
                    <table>
                        <thead><tr><th>Payslip #</th><th>Month</th><th>Gross</th><th>Deductions (PF+PT+TDS)</th><th>Net Pay</th><th>Action</th></tr></thead>
                        <tbody>
                        @forelse ($payslips as $ps)
                            <tr>
                                <td><code>{{ $ps->payslip_number }}</code></td>
                                <td>{{ sprintf('%02d/%04d', $ps->pay_month, $ps->pay_year) }}</td>
                                <td>₹{{ number_format($ps->gross_pay) }}</td>
                                <td>₹{{ number_format($ps->total_deductions) }}</td>
                                <td><strong style="color: #059669;">₹{{ number_format($ps->net_pay) }}</strong></td>
                                <td><a class="btn btn-sm" target="_blank" href="{{ route('org.portal.payslips.print', ['orgSlug' => $orgSlug, 'payslip' => $ps->id]) }}">Print / PDF</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" style="color: var(--muted);">No payslips have been released yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </main>
    </div>
@endif
</body>
</html>
