@extends('admin.layout')

@section('title', 'My HR Portal - Employee Self-Service')

@section('content')
    <div class="header" style="display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap;">
        <div>
            <div class="eyebrow">Employee Self-Service</div>
            <h1>Welcome, {{ $user->name }}</h1>
            <p class="help">
                {{ $user->hrProfile?->designation ?: 'Team Member' }}
                @if ($user->hrProfile?->department)
                    · {{ $user->hrProfile->department->name }}
                @endif
                @if ($user->employee_id)
                    · ID: <code>{{ $user->employee_id }}</code>
                @endif
            </p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="{{ route('admin.ess.leaves') }}" style="background: var(--aprilo-green-deep); color: #fff; padding: 10px 16px; border-radius: 8px; font-size: 13px; font-weight: 600;">
                + Apply Leave / WFH
            </a>
            <a href="{{ route('admin.ess.requests') }}" style="background: var(--surface); color: var(--ink); border: 1px solid var(--line); padding: 10px 16px; border-radius: 8px; font-size: 13px; font-weight: 600;">
                Raise Special Request
            </a>
        </div>
    </div>

    <!-- Leave Balances Strip -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px;">
        @foreach ($balances as $balance)
            <div class="card" style="padding: 16px 18px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted);">
                        {{ $balance->leaveType?->name ?? 'Leave' }}
                    </span>
                    <code style="font-size: 11px;">{{ $balance->leaveType?->code }}</code>
                </div>
                <div style="font-family: 'Outfit', sans-serif; font-size: 28px; font-weight: 800; color: var(--aprilo-green-deep); margin-top: 6px;">
                    {{ $balance->remaining_days }} <span style="font-size: 13px; font-weight: 500; color: var(--muted);">/ {{ $balance->allocated_days }}d</span>
                </div>
                <div style="font-size: 11.5px; color: var(--muted); margin-top: 4px;">
                    Used: {{ $balance->used_days }} days ({{ $balance->year }})
                </div>
            </div>
        @endforeach
    </div>

    <!-- Digital ID Card & Recent Requests -->
    <div style="display: grid; grid-template-columns: 0.9fr 1.1fr; gap: 20px; align-items: start;">
        <div class="card">
            <h3 style="margin: 0 0 14px; font-size: 15px;">Digital Employee ID Card</h3>
            @if ($user->idCard)
                <div style="border-radius: 12px; padding: 18px; background: linear-gradient(135deg, #065F46, #047857); color: #fff;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                        <span style="font-weight: 800; font-family: 'Outfit', sans-serif; font-size: 15px;">{{ $user->organization->name }}</span>
                        <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; padding: 3px 8px; border-radius: 999px; background: rgba(255,255,255,0.2);">
                            {{ strtoupper($user->idCard->status) }}
                        </span>
                    </div>
                    <div style="font-size: 18px; font-weight: 700;">{{ $user->name }}</div>
                    <div style="font-size: 12px; opacity: 0.85; margin-top: 2px;">
                        {{ $user->hrProfile?->designation ?: 'Employee' }}
                        @if ($user->hrProfile?->department)
                            · {{ $user->hrProfile->department->name }}
                        @endif
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.2); font-size: 11.5px;">
                        <div>
                            <div style="opacity: 0.7; font-size: 10px;">CARD NUMBER</div>
                            <div style="font-family: monospace; font-weight: 700;">{{ $user->idCard->card_number }}</div>
                        </div>
                        <div>
                            <div style="opacity: 0.7; font-size: 10px;">VALID UNTIL</div>
                            <div style="font-weight: 600;">{{ \Carbon\Carbon::parse($user->idCard->expiry_date)->format('M d, Y') }}</div>
                        </div>
                    </div>
                </div>
            @else
                <p style="font-size: 13px; color: var(--muted); margin: 0;">Your digital ID card has not been issued yet. Contact HR or raise a Special Request.</p>
            @endif
        </div>

        <div class="card" style="padding: 0; overflow: hidden;">
            <div style="padding: 16px 20px; border-bottom: 1px solid var(--line); display: flex; justify-content: space-between; align-items: center;">
                <h3 style="margin: 0; font-size: 15px;">Recent Special Requests</h3>
                <a href="{{ route('admin.ess.requests') }}" style="font-size: 12px; font-weight: 600; color: var(--aprilo-green-dark);">View All →</a>
            </div>
            @if ($recentRequests->isEmpty())
                <div style="padding: 24px; text-align: center; color: var(--muted); font-size: 13px;">
                    No special requests submitted yet.
                </div>
            @else
                <table>
                    <thead>
                        <tr>
                            <th>Ticket</th>
                            <th>Subject</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentRequests as $req)
                            <tr>
                                <td><code>{{ $req->request_number }}</code></td>
                                <td>
                                    <strong>{{ $req->subject }}</strong>
                                    <div style="font-size: 11px; color: var(--muted);">{{ $req->category_label }}</div>
                                </td>
                                <td>
                                    <span class="pill" style="font-size: 11px;">{{ \App\Models\HrSpecialRequest::STATUSES[$req->status] ?? $req->status }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
