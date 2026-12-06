@extends('admin.layout')

@section('title', 'Employees & Organization - Aprilo HR')

@section('content')
    <div class="header">
        <div>
            <div class="eyebrow">HR Operations</div>
            <h1>Employees, Departments &amp; ID Validation</h1>
            <p class="help">Manage employee master records, organizational departments, reporting managers, and badge identity validation.</p>
        </div>
    </div>

    <!-- Top Action Grid: Add Employee + Departments & ID Validation -->
    <div style="display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 20px; margin-bottom: 24px; align-items: start;">
        <!-- Add New Employee -->
        <div class="card">
            <h3 style="margin: 0 0 12px; font-size: 15px;">Add Employee to Directory</h3>
            <form method="POST" action="{{ route('admin.employees.store') }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: grid; gap: 12px;">
                @csrf
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <label class="field">
                        Full Name
                        <input name="name" type="text" placeholder="e.g. Priya Sharma" required>
                    </label>
                    <label class="field">
                        Employee ID
                        <input name="employee_id" type="text" placeholder="e.g. EMP-2026-104" required>
                    </label>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <label class="field">
                        Work Email
                        <input name="email" type="email" placeholder="priya@company.com" required>
                    </label>
                    <label class="field">
                        Temporary Password
                        <input name="password" type="password" placeholder="Min 6 characters" required>
                    </label>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                    <label class="field">
                        Role
                        <select name="role" required>
                            <option value="employee">Employee / Staff</option>
                            <option value="dept_manager">Department Manager</option>
                            <option value="hr_admin">HR Administrator</option>
                        </select>
                    </label>
                    <label class="field">
                        Department
                        <select name="department_id">
                            <option value="">-- Unassigned --</option>
                            @foreach ($departments ?? [] as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        Reporting Manager
                        <select name="manager_id">
                            <option value="">-- None --</option>
                            @foreach ($employees as $mgr)
                                <option value="{{ $mgr->id }}">{{ $mgr->name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                    <label class="field">
                        Designation
                        <input name="designation" type="text" placeholder="e.g. Software Engineer">
                    </label>
                    <label class="field">
                        Employment Type
                        <select name="employment_type">
                            <option value="full_time">Full-Time</option>
                            <option value="part_time">Part-Time</option>
                            <option value="contract">Contract</option>
                            <option value="intern">Intern</option>
                        </select>
                    </label>
                    <label class="field">
                        Work Mode
                        <select name="work_mode">
                            <option value="onsite">On-site</option>
                            <option value="hybrid">Hybrid</option>
                            <option value="remote">Remote</option>
                        </select>
                    </label>
                </div>
                <button type="submit" style="margin: 0; background: var(--aprilo-green-deep); color: #fff; width: auto; justify-self: start; padding: 10px 20px;">
                    + Add Employee
                </button>
            </form>
        </div>

        <!-- Right Column: Departments + ID Validation -->
        <div style="display: grid; gap: 20px;">
            <!-- Departments -->
            <div class="card">
                <h3 style="margin: 0 0 10px; font-size: 15px;">Departments</h3>
                <form method="POST" action="{{ route('admin.hr.departments.store') }}" style="margin: 0 0 14px; padding: 0; border: 0; box-shadow: none; display: flex; gap: 8px;">
                    @csrf
                    <input name="name" type="text" placeholder="Department name (e.g. Engineering)" required style="flex: 1; padding: 8px 10px;">
                    <input name="code" type="text" placeholder="Code" style="width: 78px; padding: 8px 10px;">
                    <button type="submit" style="margin: 0; width: auto; padding: 0 14px; background: var(--aprilo-green-deep); color: #fff;">Add</button>
                </form>

                @if (($departments ?? collect())->isEmpty())
                    <p style="font-size: 12.5px; color: var(--muted); margin: 0;">No departments added yet.</p>
                @else
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        @foreach ($departments as $dept)
                            <div style="display: inline-flex; align-items: center; gap: 8px; padding: 5px 10px; border-radius: 999px; background: #f8fafc; border: 1px solid var(--line); font-size: 12px;">
                                <strong>{{ $dept->name }}</strong>
                                <span style="color: var(--muted);">({{ $dept->profiles_count }})</span>
                                <form method="POST" action="{{ route('admin.hr.departments.destroy', $dept->id) }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Delete department" style="background: none; color: #b91c1c; padding: 0; margin: 0; width: auto; font-size: 12px; cursor: pointer;">×</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Employee ID Validation -->
            <div class="card">
                <h3 style="margin: 0 0 8px; font-size: 15px;">Employee ID Card Validation</h3>
                <form method="POST" action="{{ route('admin.employees.validate') }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: flex; gap: 8px;">
                    @csrf
                    <input name="employee_id" type="text" placeholder="e.g. EMP-2026-987" value="{{ $searchedEmployee }}" required style="flex: 1; padding: 8px 10px;">
                    <button type="submit" style="margin: 0; width: auto; padding: 0 16px;">Validate</button>
                </form>

                @if ($searchedEmployee)
                    <div style="margin-top: 14px; border-radius: 8px; border: 1px solid var(--line); overflow: hidden; background: #faf9f6;">
                        @if ($validatedEmployee)
                            <div style="background: #e6f7ed; color: #1f7a3f; font-weight: 700; font-size: 12.5px; padding: 8px 12px;">
                                VALID EMPLOYEE IDENTITY — ACTIVE
                            </div>
                            <div style="padding: 12px; font-size: 12.5px; display: grid; gap: 4px;">
                                <div><strong>{{ $validatedEmployee->name }}</strong> (<code>{{ $validatedEmployee->employee_id }}</code>)</div>
                                <div style="color: var(--muted);">{{ $validatedEmployee->email }}</div>
                                <div>
                                    ID Card:
                                    @if ($validatedEmployee->idCard)
                                        <strong>{{ $validatedEmployee->idCard->card_number }}</strong> ({{ ucfirst($validatedEmployee->idCard->status) }})
                                    @else
                                        <span style="color: #b27300;">Not Issued</span>
                                    @endif
                                </div>
                            </div>
                        @else
                            <div style="background: #fdf2f2; color: #b82c2c; font-weight: 700; font-size: 12.5px; padding: 8px 12px;">
                                INVALID EMPLOYEE ID — NOT FOUND
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Employee Directory Table -->
    <div class="card" style="padding: 0; overflow: hidden;">
        <div style="padding: 16px 20px; border-bottom: 1px solid var(--line); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="font-size: 15px; margin: 0;">Employee Directory ({{ $employees->count() }})</h3>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Employee ID</th>
                    <th>Department &amp; Designation</th>
                    <th>Role</th>
                    <th>Work Mode / Status</th>
                    <th>Update Profile</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($employees as $employee)
                    <tr>
                        <td>
                            <strong>{{ $employee->name }}</strong>
                            <div style="font-size: 11px; color: var(--muted);">{{ $employee->email }}</div>
                        </td>
                        <td><code>{{ $employee->employee_id ?: 'N/A' }}</code></td>
                        <td style="font-size: 12.5px;">
                            <div><strong>{{ $employee->hrProfile?->department?->name ?? 'Unassigned' }}</strong></div>
                            <div style="font-size: 11px; color: var(--muted);">
                                {{ $employee->hrProfile?->designation ?: 'No title' }}
                                @if ($employee->hrProfile?->manager)
                                    · Mgr: {{ $employee->hrProfile->manager->name }}
                                @endif
                            </div>
                        </td>
                        <td>
                            <span class="pill" style="text-transform: capitalize; font-size: 11px;">{{ str_replace('_', ' ', $employee->role_slug) }}</span>
                        </td>
                        <td style="font-size: 12px;">
                            <span class="pill" style="background: #f1f5f9; color: var(--ink); font-size: 10.5px; text-transform: capitalize;">
                                {{ $employee->hrProfile?->work_mode ?? 'onsite' }}
                            </span>
                            <span class="pill" style="background: #e6f7ed; color: #1f7a3f; font-size: 10.5px; text-transform: capitalize;">
                                {{ str_replace('_', ' ', $employee->hrProfile?->employment_status ?? 'active') }}
                            </span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.employees.update', $employee->id) }}" style="margin: 0; padding: 0; border: 0; box-shadow: none; display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                                @csrf
                                @method('PATCH')
                                <select name="department_id" style="font-size: 11.5px; padding: 4px 6px; width: 120px;">
                                    <option value="">Dept...</option>
                                    @foreach ($departments ?? [] as $dept)
                                        <option value="{{ $dept->id }}" @selected($employee->hrProfile?->department_id === $dept->id)>{{ $dept->name }}</option>
                                    @endforeach
                                </select>
                                <input type="text" name="designation" value="{{ $employee->hrProfile?->designation }}" placeholder="Title" style="font-size: 11.5px; padding: 4px 6px; width: 110px;">
                                <select name="employment_status" style="font-size: 11.5px; padding: 4px 6px; width: 100px;">
                                    @foreach (['active', 'probation', 'notice_period', 'exited', 'suspended'] as $st)
                                        <option value="{{ $st }}" @selected(($employee->hrProfile?->employment_status ?? 'active') === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" style="font-size: 11px; padding: 5px 10px; margin: 0; width: auto; background: var(--aprilo-green-deep); color: #fff;">Save</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
