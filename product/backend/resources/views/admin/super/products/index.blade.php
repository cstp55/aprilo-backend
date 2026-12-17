@extends('admin.layout')

@section('title', 'Products & Permissions Catalog — Aprilo')

@section('content')
    <div class="ap-bento-top">
        <div>
            <div class="eyebrow">Platform Infrastructure &amp; RBAC</div>
            <h1 class="ap-greeting">Products &amp; Permissions Catalog</h1>
            <p class="ap-greeting-sub">Define commercial Aprilo products, bundle granular RBAC permissions, and license tenants cleanly.</p>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('admin.roles') }}" class="btn btn-secondary">Manage Roles (RBAC)</a>
            <a href="{{ route('admin.super.products.create') }}" class="btn">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Create New Product
            </a>
        </div>
    </div>

    <!-- Bento KPI Strip (Aprilo Green / Amber / Navy — zero legacy purple) -->
    <div class="grid-4" style="margin-bottom: 18px;">
        <div class="ap-kpi-card">
            <div class="ap-kpi-lbl">Total Products Defined</div>
            <div class="ap-kpi-val">{{ $products->count() }}</div>
        </div>
        <div class="ap-kpi-card ap-kpi-tint-green">
            <div class="ap-kpi-lbl">Granular RBAC Permissions</div>
            <div class="ap-kpi-val">{{ $totalPermissionsCount }}</div>
        </div>
        <div class="ap-kpi-card ap-kpi-tint-amber">
            <div class="ap-kpi-lbl">Active Tenant Organizations</div>
            <div class="ap-kpi-val">{{ $totalActiveOrgsCount }}</div>
        </div>
        <div class="ap-kpi-card">
            <div class="ap-kpi-lbl">Product Domains</div>
            <div class="ap-kpi-val">{{ $allPermissions->count() }}</div>
        </div>
    </div>

    <!-- Commercial Product Offerings -->
    @if ($products->isNotEmpty())
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <h2 style="font-size: 16.5px; margin: 0;">Commercial Product Offerings</h2>
            <span class="help">SuperAdmin has full access; tenants see only licensed products.</span>
        </div>
        <div class="grid-2" style="margin-bottom: 20px;">
            @foreach ($products as $prod)
                <div class="card" style="display: flex; flex-direction: column; justify-content: space-between; gap: 12px;">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                            <div>
                                <span class="pill" style="background: var(--aprilo-green-soft); color: var(--aprilo-green-deep); margin-bottom: 6px; text-transform: capitalize;">
                                    {{ str_replace('_', ' ', $prod->category) }}
                                </span>
                                <h3 style="margin: 0; font-size: 17px;">{{ $prod->name }}</h3>
                                <div style="font-size: 11.5px; color: var(--aprilo-muted); font-family: monospace;">{{ $prod->slug }}</div>
                            </div>
                            <div style="text-align: right;">
                                <div style="font-family: 'Outfit', sans-serif; font-size: 18px; font-weight: 700;">{{ $prod->currency }} {{ number_format($prod->price, 0) }}</div>
                                <span class="help">{{ str_replace('_', ' ', $prod->product_type) }}</span>
                            </div>
                        </div>
                        <p class="help" style="margin: 8px 0 12px;">{{ $prod->short_description ?: 'No description provided.' }}</p>
                        <div style="display: flex; flex-wrap: wrap; gap: 5px;">
                            @foreach ($prod->permissions->take(8) as $p)
                                <span style="font-size: 11px; background: var(--aprilo-surface-alt); border: 1px solid var(--aprilo-border); color: var(--aprilo-navy); padding: 2px 7px; border-radius: 6px; font-family: monospace;">{{ $p->slug }}</span>
                            @endforeach
                            @if ($prod->permissions->count() > 8)
                                <span class="help">+{{ $prod->permissions->count() - 8 }} more</span>
                            @endif
                        </div>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 12px; border-top: 1px solid var(--aprilo-border);">
                        <span class="help">Licensed Tenants: <strong style="color: var(--aprilo-navy);">{{ $prod->organizations_count }}</strong></span>
                        <a href="{{ route('admin.super.products.edit', $prod) }}" class="btn btn-secondary" style="padding: 5px 12px; font-size: 12px;">Edit &amp; Permissions</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Rich Searchable, Filterable, Sortable, Paginated Permissions Matrix -->
    <div class="ap-dt-card" data-aprilo-table>
        <div class="ap-dt-toolbar">
            <div class="ap-dt-filters">
                <input type="search" class="ap-dt-search" data-dt-search placeholder="Search permission slug, name, or scope...">
                <select data-dt-filter="domain">
                    <option value="all">All Domains ({{ $allPermissions->count() }})</option>
                    @foreach ($allPermissions->keys() as $cat)
                        <option value="{{ strtolower((string) $cat) }}">{{ ucfirst(str_replace('_', ' ', (string) $cat)) }}</option>
                    @endforeach
                </select>
            </div>
            <select data-dt-per-page>
                <option value="15">15 / page</option>
                <option value="25">25 / page</option>
                <option value="50">50 / page</option>
            </select>
        </div>

        <div class="ap-dt-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th data-sort>Domain</th>
                        <th data-sort>Permission Slug</th>
                        <th data-sort>Display Name</th>
                        <th>Description &amp; Scope</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($allPermissions as $category => $perms)
                        @foreach ($perms as $perm)
                            <tr data-row data-domain="{{ strtolower((string) $category) }}">
                                <td data-val="{{ $category }}">
                                    <span class="pill" style="background: var(--aprilo-surface-alt); color: var(--aprilo-navy); text-transform: capitalize;">
                                        {{ str_replace('_', ' ', (string) $category) }}
                                    </span>
                                </td>
                                <td data-val="{{ $perm->slug }}">
                                    <code style="font-size: 12px; background: var(--aprilo-green-soft); color: var(--aprilo-green-deep); padding: 2px 7px; border-radius: 6px;">{{ $perm->slug }}</code>
                                </td>
                                <td data-val="{{ $perm->name }}" style="font-weight: 600;">{{ $perm->name }}</td>
                                <td class="help">{{ $perm->description ?: 'Granular platform permission' }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    <tr data-empty style="display: none;">
                        <td colspan="4" style="text-align: center; padding: 28px; color: var(--aprilo-muted);">No permissions match your search.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="ap-dt-footer">
            <span data-dt-info>Showing permissions</span>
            <div class="ap-dt-pager">
                <button type="button" data-dt-prev>Previous</button>
                <span data-dt-page style="font-weight: 600; padding: 0 6px;">Page 1 / 1</span>
                <button type="button" data-dt-next>Next</button>
            </div>
        </div>
    </div>
@endsection
