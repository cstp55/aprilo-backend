@extends('admin.layout')

@section('title', 'Leave Requests & Policies - Aprilo HR')

@section('content')
    <div class="header" style="display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap;">
        <div>
            <div class="eyebrow">HR Operations</div>
            <h1>Leave Requests &amp; Policy Quotas</h1>
            <p class="help">Review employee leave applications, track leave balances automatically, and configure company leave types.</p>
        </div>

        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            @foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label)
                <a href="{{ route('admin.leaves', $key ? ['status' => $key] : []) }}"
                   style="padding: 7px 14px; border-radius: 8px; font-size: 12.5px; font-weight: 600; border: 1px solid var(--line); background: {{ ($statusFilter ?? '') === $key ? 'var(--aprilo-green-deep)' : 'var(--surface)' }}; color: {{ ($statusFilter ?? '') === $key ? '#fff' : 'var(--ink)' }};">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    <div class="card" style="padding: 0; overflow: hidden; margin-bottom: 24px;">
        @if ($leaves->isEmpty())
            <div style="padding: 32px; text-align: center; color: var(--muted);">
                <p style="margin: 0;">No leave requests found for this filter.</p>
            </div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Type &amp; Dates</th>
                        <th>Days</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Reviewed By</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($leaves as $leave)
                        @php
                            $days = $leave->days_count ?: (\Carbon\Carbon::parse($leave->start_date)->diffInDays(\Carbon\Carbon::parse($leave->end_date)) + 1);
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $leave->user->name }}</strong>
                                <div style="font-size: 11px; color: var(--muted);">
                                    {{ $leave->user->employee_id ?: 'N/A' }}
                                    @if ($leave->user->hrProfile?->department)
                                        · {{ $leave->user->hrProfile->department->name }}
                                    @endif
                                </div>
                            </td>
                            <td>
                                <span class="pill" style="background: #f1f5f9; color: var(--ink); font-size: 10px; padding: 2px 7px;">
                                    {{ $leave->leaveType?->name ?? 'General Leave' }}
                                </span>
                                <div style="font-size: 12.5px; margin-top: 4px;">
                                    {{ \Carbon\Carbon::parse($leave->start_date)->format('M d, Y') }} – {{ \Carbon\Carbon::parse($leave->end_date)->format('M d, Y') }}
                                </div>
                            </td>
                            <td>
                                <strong>{{ $days }}</strong>{{ $leave->is_half_day ? ' (Half)' : '' }}
                            </td>
                            <td>
                                <div style="max-width: 240px; font-size: 12.5px;">{{ $leave->reason ?: 'N/A' }}</div>
                                @if ($leave->rejection_reason)
                                    <div style="font-size: 11px; color: #b82c2c; margin-top: 4px;">Note: {{ $leave->rejection_reason }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($leave->status === 'approved')
                                    <span class="pill" style="background: #e6f7ed; color: #1f7a3f; border: 1px solid #ccefd8;">Approved</span>
                                @elseif ($leave->status === 'rejected')
                                    <span class="pill" style="background: #fdf2f2; color: #b82c2c; border: 1px solid #fbdad9;">Rejected</span>
                                @else
                                    <span class="pill" style="background: #fef8eb; color: #b27300; border: 1px solid #fdf0cc;">Pending</span>
                                @endif
                            </td>
                            <td>
                                @if ($leave->approver)
                                    <span>{{ $leave->approver->name }}</span>
                                @else
                                    <span style="color: var(--muted); font-style: italic;">Unreviewed</span>
                                @endif
                            </td>
                            <td style="text-align: right; vertical-align: middle;">
                                @if ($leave->status === 'pending')
                                    <div style="display: flex; gap: 6px; justify-content: flex-end; align-items: center;">
                                        <form method="POST" action="{{ route('admin.leaves.update', $leave->id) }}" style="margin: 0; padding: 0; width: auto; border: 0; box-shadow: none;">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="approved">
                                            <button type="submit" style="background: #1f7a3f; color: #fff; font-size: 12px; padding: 6px 12px; margin: 0; width: auto;">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.leaves.update', $leave->id) }}" style="margin: 0; padding: 0; width: auto; border: 0; box-shadow: none;">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="rejected">
                                            <button type="submit" style="background: #b82c2c; color: #fff; font-size: 12px; padding: 6px 12px; margin: 0; width: auto;">Reject</button>
                                        </form>
                                    </div>
                                @else
                                    <span style="font-size: 12px; color: var(--muted);">Completed</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <!-- Leave Policy Configuration -->
    @if (isset($leaveTypes) && auth()->user()->hasAnyPermission(['hr.leave_policies.manage', 'employee.leaves.manage']))
        <div style="display: grid; grid-template-columns: 1.3fr 0.7fr; gap: 20px; align-items: start;">
            <div class="card" style="padding: 0; overflow: hidden;">
                <div style="padding: 16px 20px; border-bottom: 1px solid var(--line);">
                    <h3 style="margin: 0; font-size: 15px;">Configured Leave Types</h3>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Leave Type</th>
                            <th>Annual Quota</th>
                            <th>Paid</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leaveTypes as $type)
                            <tr>
                                <td><code><strong>{{ $type->code }}</strong></code></td>
                                <td>{{ $type->name }}</td>
                                <td>{{ $type->annual_quota }} days/yr</td>
                                <td>
                                    <span class="pill" style="font-size: 11px; background: {{ $type->is_paid ? '#e6f7ed' : '#f1f5f9' }}; color: {{ $type->is_paid ? '#1f7a3f' : 'var(--muted)' }};">
                                        {{ $type->is_paid ? 'Paid' : 'Unpaid' }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="card">
                <h3 style="margin: 0 0 12px; font-size: 15px;">Add Leave Policy Type</h3>
                <form method="POST" action="{{ route('admin.hr.leave-types.store') }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: grid; gap: 12px;">
                    @csrf
                    <label class="field">
                        Leave Type Name
                        <input type="text" name="name" placeholder="e.g. Maternity Leave" required>
                    </label>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <label class="field">
                            Code
                            <input type="text" name="code" placeholder="e.g. ML" required>
                        </label>
                        <label class="field">
                            Annual Quota (Days)
                            <input type="number" step="0.5" min="0" max="365" name="annual_quota" value="12" required>
                        </label>
                    </div>
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px;">
                        <input type="checkbox" name="is_paid" value="1" checked style="width: auto;"> Paid Leave Policy
                    </label>
                    <button type="submit" style="margin: 0; background: var(--aprilo-green-deep); color: #fff;">Add Leave Type</button>
                </form>
            </div>
        </div>
    @endif
@endsection
