@extends('admin.layout')

@section('title', 'My Special Requests - Employee Self-Service')

@section('content')
    <div class="header">
        <div>
            <div class="eyebrow">Employee Self-Service</div>
            <h1>Special HR Requests</h1>
            <p class="help">Request NOC letters, salary certificates, IT assets, reimbursements, shift changes, or submit a confidential grievance.</p>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 0.9fr 1.1fr; gap: 20px; align-items: start;">
        <!-- New Request Form -->
        <div class="card">
            <h3 style="margin: 0 0 12px; font-size: 15px;">Submit New Request</h3>
            <form method="POST" action="{{ route('admin.ess.requests.store') }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: grid; gap: 12px;">
                @csrf
                <label class="field">
                    Request Category
                    <select name="category" required>
                        @foreach ($categories as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    Subject
                    <input type="text" name="subject" placeholder="e.g. Salary Certificate for Bank Loan" required>
                </label>
                <label class="field">
                    Priority
                    <select name="priority" required>
                        <option value="low">Low</option>
                        <option value="normal" selected>Normal</option>
                        <option value="high">High</option>
                        <option value="urgent">Urgent</option>
                    </select>
                </label>
                <label class="field">
                    Details
                    <textarea name="description" rows="4" placeholder="Provide complete details so HR can process this quickly..." required></textarea>
                </label>
                <label style="display: flex; align-items: center; gap: 8px; font-size: 12.5px;">
                    <input type="checkbox" name="is_confidential" value="1" style="width: auto;"> Mark as Confidential (HR Admin only)
                </label>
                <button type="submit" style="margin: 0; background: var(--aprilo-green-deep); color: #fff;">Submit Request</button>
            </form>
        </div>

        <!-- My Request History -->
        <div class="card" style="padding: 0; overflow: hidden;">
            <div style="padding: 16px 20px; border-bottom: 1px solid var(--line);">
                <h3 style="margin: 0; font-size: 15px;">My Submitted Requests</h3>
            </div>
            @if ($myRequests->isEmpty())
                <div style="padding: 28px; text-align: center; color: var(--muted); font-size: 13px;">
                    You have not submitted any special HR requests yet.
                </div>
            @else
                <table>
                    <thead>
                        <tr>
                            <th>Ticket</th>
                            <th>Category &amp; Subject</th>
                            <th>Status</th>
                            <th>HR Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($myRequests as $req)
                            <tr>
                                <td><code>{{ $req->request_number }}</code></td>
                                <td>
                                    <strong>{{ $req->subject }}</strong>
                                    <div style="font-size: 11px; color: var(--muted);">{{ $req->category_label }}</div>
                                </td>
                                <td><span class="pill" style="font-size: 11px;">{{ \App\Models\HrSpecialRequest::STATUSES[$req->status] ?? $req->status }}</span></td>
                                <td style="font-size: 12px; color: var(--muted);">{{ $req->resolution_notes ?: 'Pending HR review' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
