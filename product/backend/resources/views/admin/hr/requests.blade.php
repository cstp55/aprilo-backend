@extends('admin.layout')

@section('title', 'HR Special Requests Desk - Aprilo HR')

@section('content')
    <div class="header" style="display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap;">
        <div>
            <div class="eyebrow">HR Operations</div>
            <h1>Special Requests &amp; HR Service Desk</h1>
            <p class="help">Process employee requests for NOCs, salary certificates, IT assets, reimbursements, shift changes, and confidential grievances.</p>
        </div>

        <form method="GET" action="{{ route('admin.hr.requests') }}" style="display: flex; gap: 8px; margin: 0; padding: 0; border: 0; box-shadow: none; width: auto;">
            <select name="category" onchange="this.form.submit()" style="padding: 8px 12px; font-size: 13px;">
                <option value="">All Categories</option>
                @foreach ($categories as $key => $label)
                    <option value="{{ $key }}" @selected($categoryFilter === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" style="padding: 8px 12px; font-size: 13px;">
                <option value="">All Statuses</option>
                @foreach ($statuses as $key => $label)
                    <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="card" style="padding: 0; overflow: hidden;">
        @if ($specialRequests->isEmpty())
            <div style="padding: 36px; text-align: center; color: var(--muted);">
                <p style="margin: 0;">No special HR requests match your filter.</p>
            </div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Request #</th>
                        <th>Employee</th>
                        <th>Category &amp; Subject</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Update Resolution</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($specialRequests as $req)
                        <tr>
                            <td>
                                <code><strong>{{ $req->request_number }}</strong></code>
                                <div style="font-size: 11px; color: var(--muted);">{{ $req->created_at->format('M d, Y') }}</div>
                            </td>
                            <td>
                                <strong>{{ $req->user->name }}</strong>
                                <div style="font-size: 11px; color: var(--muted);">
                                    {{ $req->user->employee_id ?: 'No ID' }}
                                    @if ($req->user->hrProfile?->department)
                                        · {{ $req->user->hrProfile->department->name }}
                                    @endif
                                </div>
                            </td>
                            <td style="max-width: 300px;">
                                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <span class="pill" style="background: #f1f5f9; color: var(--ink); font-size: 10px; padding: 2px 8px;">{{ $req->category_label }}</span>
                                    @if ($req->is_confidential)
                                        <span class="pill" style="background: #fef2f2; color: #b91c1c; font-size: 10px; padding: 2px 8px;">Confidential</span>
                                    @endif
                                </div>
                                <div style="font-weight: 600; font-size: 13px; margin-top: 4px;">{{ $req->subject }}</div>
                                <div style="font-size: 12px; color: var(--muted); margin-top: 2px;">{{ $req->description }}</div>
                            </td>
                            <td>
                                <span class="pill" style="text-transform: capitalize; font-size: 11px; background: {{ $req->priority === 'urgent' ? '#fef2f2' : ($req->priority === 'high' ? '#fff7ed' : '#f8fafc') }}; color: {{ $req->priority === 'urgent' ? '#b91c1c' : ($req->priority === 'high' ? '#c2410c' : 'var(--ink)') }};">
                                    {{ $req->priority }}
                                </span>
                            </td>
                            <td>
                                <span class="pill" style="font-size: 11px; background: {{ in_array($req->status, ['approved', 'completed']) ? '#e6f7ed' : ($req->status === 'rejected' ? '#fdf2f2' : '#eff6ff') }}; color: {{ in_array($req->status, ['approved', 'completed']) ? '#1f7a3f' : ($req->status === 'rejected' ? '#b82c2c' : '#1d4ed8') }};">
                                    {{ $statuses[$req->status] ?? $req->status }}
                                </span>
                                @if ($req->assignee)
                                    <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">By {{ $req->assignee->name }}</div>
                                @endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('admin.hr.requests.update', $req->id) }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: grid; gap: 6px; min-width: 210px;">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status" style="font-size: 12px; padding: 6px 8px;">
                                        @foreach ($statuses as $key => $label)
                                            <option value="{{ $key }}" @selected($req->status === $key)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="resolution_notes" value="{{ $req->resolution_notes }}" placeholder="Resolution / letter ref..." style="font-size: 12px; padding: 6px 8px;">
                                    <button type="submit" style="font-size: 11px; padding: 6px 10px; margin: 0; width: auto; background: var(--aprilo-green-deep); color: #fff;">Save Update</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
