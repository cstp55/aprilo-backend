@extends('admin.layout')

@section('title', 'My Leaves & WFH - Employee Self-Service')

@section('content')
    <div class="header">
        <div>
            <div class="eyebrow">Employee Self-Service</div>
            <h1>My Leaves &amp; Work From Home</h1>
            <p class="help">Submit new leave or WFH requests and track approval status in real time.</p>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; align-items: start;">
        <!-- Apply Leave Form -->
        <div class="card">
            <h3 style="margin: 0 0 12px; font-size: 15px;">Apply for Leave</h3>
            <form method="POST" action="{{ route('admin.ess.leaves.store') }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: grid; gap: 12px;">
                @csrf
                <label class="field">
                    Leave Type
                    <select name="leave_type_id" required>
                        @foreach ($leaveTypes as $type)
                            <option value="{{ $type->id }}">{{ $type->name }} ({{ $type->code }})</option>
                        @endforeach
                    </select>
                </label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <label class="field">
                        Start Date
                        <input type="date" name="start_date" value="{{ date('Y-m-d') }}" required>
                    </label>
                    <label class="field">
                        End Date
                        <input type="date" name="end_date" value="{{ date('Y-m-d') }}" required>
                    </label>
                </div>
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px;">
                    <input type="checkbox" name="is_half_day" value="1" style="width: auto;"> Half-day leave (0.5 day)
                </label>
                <label class="field">
                    Reason
                    <textarea name="reason" rows="2" placeholder="Briefly describe the reason for leave..." required></textarea>
                </label>
                <button type="submit" style="margin: 0; background: var(--aprilo-green-deep); color: #fff;">Submit Leave Request</button>
            </form>
        </div>

        <!-- Apply WFH Form -->
        <div class="card">
            <h3 style="margin: 0 0 12px; font-size: 15px;">Request Work From Home (WFH)</h3>
            <form method="POST" action="{{ route('admin.ess.wfh.store') }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: grid; gap: 12px;">
                @csrf
                <label class="field">
                    WFH Date
                    <input type="date" name="date" value="{{ date('Y-m-d') }}" required>
                </label>
                <label class="field">
                    Reason / Plan
                    <textarea name="reason" rows="4" placeholder="Reason for remote work..." required></textarea>
                </label>
                <button type="submit" style="margin: 0; background: var(--aprilo-green-deep); color: #fff;">Submit WFH Request</button>
            </form>
        </div>
    </div>

    <!-- My Leave History -->
    <div class="card" style="padding: 0; overflow: hidden; margin-bottom: 24px;">
        <div style="padding: 16px 20px; border-bottom: 1px solid var(--line);">
            <h3 style="margin: 0; font-size: 15px;">My Leave Applications</h3>
        </div>
        @if ($myLeaves->isEmpty())
            <div style="padding: 24px; text-align: center; color: var(--muted); font-size: 13px;">No leave applications yet.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Dates</th>
                        <th>Days</th>
                        <th>Reason</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($myLeaves as $leave)
                        <tr>
                            <td><code>{{ $leave->leaveType?->code ?? 'GEN' }}</code> {{ $leave->leaveType?->name ?? 'General' }}</td>
                            <td>{{ \Carbon\Carbon::parse($leave->start_date)->format('M d, Y') }} – {{ \Carbon\Carbon::parse($leave->end_date)->format('M d, Y') }}</td>
                            <td>{{ $leave->days_count ?: 1 }}</td>
                            <td>{{ $leave->reason }}</td>
                            <td>
                                <span class="pill" style="text-transform: capitalize;">{{ $leave->status }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <!-- My WFH History -->
    <div class="card" style="padding: 0; overflow: hidden;">
        <div style="padding: 16px 20px; border-bottom: 1px solid var(--line);">
            <h3 style="margin: 0; font-size: 15px;">My WFH Requests</h3>
        </div>
        @if ($myWfh->isEmpty())
            <div style="padding: 24px; text-align: center; color: var(--muted); font-size: 13px;">No WFH requests yet.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reason</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($myWfh as $wfh)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($wfh->date)->format('M d, Y') }}</td>
                            <td>{{ $wfh->reason }}</td>
                            <td><span class="pill" style="text-transform: capitalize;">{{ $wfh->status }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
