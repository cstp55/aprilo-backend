@extends('admin.layout')

@section('title', 'Organizations Directory — Aprilo Platform')

@section('content')
    <!-- Top Header with Right-Top "+ Add Organization" Drawer Trigger -->
    <div class="ap-bento-top">
        <div>
            <div class="eyebrow">Platform Directory</div>
            <h1 class="ap-greeting">Organizations</h1>
            <p class="ap-greeting-sub">Manage client tenants, plan tiers, licensed products, and owner accounts from one unified directory.</p>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('admin.super.products') }}" class="btn btn-secondary">Products &amp; Permissions</a>
            <button type="button" class="btn" data-drawer-open="addOrgDrawer">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Add Organization
            </button>
        </div>
    </div>

    <!-- Compact Bento Summary Strip -->
    <div class="grid-4" style="margin-bottom: 16px;">
        <div class="ap-kpi-card">
            <div class="ap-kpi-lbl">Registered Organizations</div>
            <div class="ap-kpi-val">{{ $organizations->total() }}</div>
        </div>
        <div class="ap-kpi-card ap-kpi-tint-green">
            <div class="ap-kpi-lbl">Active Tenants</div>
            <div class="ap-kpi-val">{{ $organizations->where('status', 'active')->count() }}</div>
        </div>
        <div class="ap-kpi-card ap-kpi-tint-amber">
            <div class="ap-kpi-lbl">Total Users (Page)</div>
            <div class="ap-kpi-val">{{ $organizations->sum('users_count') }}</div>
        </div>
        <div class="ap-kpi-card">
            <div class="ap-kpi-lbl">AI Queries Processed</div>
            <div class="ap-kpi-val">{{ $organizations->sum('questions_count') }}</div>
        </div>
    </div>

    <!-- Rich Enterprise DataTable (Search, Filter, Sort, Pagination) -->
    <div class="ap-dt-card" data-aprilo-table>
        <div class="ap-dt-toolbar">
            <div class="ap-dt-filters">
                <input type="search" class="ap-dt-search" data-dt-search placeholder="Search organization name, UUID, or plan...">
                <select data-dt-filter="plan">
                    <option value="all">All Plans</option>
                    <option value="basic">Basic</option>
                    <option value="starter">Starter</option>
                    <option value="growth">Growth</option>
                    <option value="enterprise">Enterprise</option>
                </select>
                <select data-dt-filter="status">
                    <option value="all">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="trial">Trial</option>
                    <option value="suspended">Suspended</option>
                </select>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <select data-dt-per-page>
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                </select>
            </div>
        </div>

        <div class="ap-dt-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th data-sort>Organization</th>
                        <th data-sort>Users</th>
                        <th data-sort>Sources</th>
                        <th data-sort>AI Queries</th>
                        <th data-sort>Status</th>
                        <th data-sort>Plan</th>
                        <th data-sort>Created</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($organizations as $org)
                        <tr data-row data-plan="{{ strtolower((string) ($org->plan ?? 'basic')) }}" data-status="{{ strtolower((string) ($org->status ?? 'active')) }}">
                            <td data-val="{{ $org->name }}">
                                <div style="font-weight: 600; color: var(--aprilo-navy);">{{ $org->name }}</div>
                                <div style="font-size: 11px; color: var(--aprilo-muted); font-family: monospace;">{{ substr($org->id, 0, 12) }}…</div>
                            </td>
                            <td data-val="{{ $org->users_count }}" style="font-weight: 600; font-variant-numeric: tabular-nums;">{{ $org->users_count }}</td>
                            <td data-val="{{ $org->knowledge_sources_count }}" style="font-variant-numeric: tabular-nums;">{{ $org->knowledge_sources_count }}</td>
                            <td data-val="{{ $org->questions_count }}" style="font-variant-numeric: tabular-nums;">{{ $org->questions_count }}</td>
                            <td data-val="{{ $org->status }}">
                                <span class="pill" style="background: {{ $org->status === 'active' ? '#ECF8F2' : ($org->status === 'suspended' ? '#FDEEEE' : '#FEF5E7') }}; color: {{ $org->status === 'active' ? '#087D4A' : ($org->status === 'suspended' ? '#B91C1C' : '#9A5308') }}; text-transform: capitalize;">
                                    {{ $org->status ?? 'active' }}
                                </span>
                            </td>
                            <td data-val="{{ $org->plan ?? 'basic' }}">
                                <span class="pill" style="background: var(--aprilo-surface-alt); color: var(--aprilo-navy); text-transform: uppercase; font-size: 11px;">
                                    {{ $org->plan ?? 'basic' }}
                                </span>
                            </td>
                            <td data-val="{{ $org->created_at?->timestamp ?? 0 }}" style="white-space: nowrap; color: var(--aprilo-muted);">
                                {{ $org->created_at ? $org->created_at->format('M d, Y') : '—' }}
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a class="btn btn-secondary" style="padding: 5px 11px; font-size: 12px;" href="{{ route('admin.super.organizations.show', $org) }}">Details</a>
                                <a class="btn" style="padding: 5px 11px; font-size: 12px;" href="{{ route('admin.super.organizations.subscriptions', $org) }}">Manage Access</a>
                            </td>
                        </tr>
                    @endforeach
                    <tr data-empty style="display: none;">
                        <td colspan="8" style="text-align: center; padding: 28px; color: var(--aprilo-muted);">No organizations match your search or filters.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="ap-dt-footer">
            <span data-dt-info>Showing organizations</span>
            <div class="ap-dt-pager">
                <button type="button" data-dt-prev>Previous</button>
                <span data-dt-page style="font-weight: 600; padding: 0 6px;">Page 1 / 1</span>
                <button type="button" data-dt-next>Next</button>
            </div>
        </div>
    </div>

    @if ($organizations->hasPages())
        <div style="margin-top: 14px;">{{ $organizations->links() }}</div>
    @endif

    <!-- SLIDE-OVER DRAWER: ADD ORGANIZATION (Clean, Hidden Until Clicked) -->
    <div class="ap-drawer-bg {{ $errors->any() ? 'open' : '' }}" id="addOrgDrawer" role="dialog" aria-modal="true" aria-label="Add organization">
        <div class="ap-drawer-panel">
            <div class="ap-drawer-head">
                <div>
                    <h2 style="margin: 0; font-size: 18px;">Add Organization</h2>
                    <p class="help" style="margin: 2px 0 0;">Create a tenant and its primary owner account.</p>
                </div>
                <button type="button" class="btn btn-secondary" style="padding: 5px 11px;" data-drawer-close>Close</button>
            </div>
            <form method="POST" action="{{ route('admin.super.organizations.store') }}" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
                @csrf
                <div class="ap-drawer-body">
                    <div class="grid-2" style="gap: 12px;">
                        <label class="field">Organization name *<input name="name" value="{{ old('name') }}" required placeholder="e.g., Acme Technologies"></label>
                        <label class="field">Organization email *<input name="email" type="email" value="{{ old('email') }}" required placeholder="ops@acme.com"></label>
                        <label class="field">Website<input name="website" type="url" value="{{ old('website') }}" placeholder="https://acme.com"></label>
                        <label class="field">Country<input name="country" value="{{ old('country', 'India') }}"></label>
                        <label class="field">Industry<input name="industry" value="{{ old('industry') }}" placeholder="SaaS / Healthcare"></label>
                        <label class="field">Team size<input name="team_size" value="{{ old('team_size') }}" placeholder="50-100"></label>
                        <label class="field">Timezone<input name="timezone" value="{{ old('timezone', 'Asia/Kolkata') }}"></label>
                        <label class="field">Organization status
                            <select name="status" required>
                                <option value="active">Active</option>
                                <option value="trial">Trial</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </label>
                    </div>
                    <div style="margin: 16px 0 10px; padding-top: 14px; border-top: 1px solid var(--aprilo-border); font-size: 12.5px; font-weight: 700; color: var(--aprilo-navy);">Primary Owner Account</div>
                    <div class="grid-2" style="gap: 12px;">
                        <label class="field">Owner full name *<input name="owner_name" value="{{ old('owner_name') }}" required></label>
                        <label class="field">Owner username *<input name="owner_username" value="{{ old('owner_username') }}" required></label>
                        <label class="field">Owner email *<input name="owner_email" type="email" value="{{ old('owner_email') }}" required></label>
                        <label class="field">Owner password *<input name="owner_password" type="password" minlength="8" required></label>
                        <label class="field">Confirm password *<input name="owner_password_confirmation" type="password" minlength="8" required></label>
                    </div>
                </div>
                <div class="ap-drawer-foot">
                    <button type="button" class="btn btn-secondary" data-drawer-close>Cancel</button>
                    <button type="submit" class="btn">Create Organization</button>
                </div>
            </form>
        </div>
    </div>
@endsection
