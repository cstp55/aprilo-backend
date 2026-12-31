@extends('admin.layout')

@section('title', 'Platform Control Panel — Aprilo')

@section('content')
    <div class="ap-bento-top">
        <div>
            <div class="eyebrow">Aprilo Platform</div>
            <h1 class="ap-greeting">Control Panel</h1>
            <p class="ap-greeting-sub">Tenants, signed licences and extensions for Aprilo DineFlow.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="notice">{{ $errors->first() }}</div>
    @endif

    @unless ($product)
        <div class="notice">DineFlow product is not seeded. Run <code>php artisan db:seed --class=ApriloDineFlowProductSeeder</code>.</div>
    @endunless

    <div class="grid-4" style="margin-bottom: 18px;">
        <div class="ap-kpi-card"><div class="ap-kpi-lbl">Tenants</div><div class="ap-kpi-val">{{ $tenants->count() }}</div></div>
        <div class="ap-kpi-card ap-kpi-tint-green"><div class="ap-kpi-lbl">Active licences</div><div class="ap-kpi-val">{{ $licences->where('status', 'active')->count() }}</div></div>
        <div class="ap-kpi-card ap-kpi-tint-amber"><div class="ap-kpi-lbl">Revoked</div><div class="ap-kpi-val">{{ $licences->where('status', 'revoked')->count() }}</div></div>
        <div class="ap-kpi-card"><div class="ap-kpi-lbl">Extensions</div><div class="ap-kpi-val">{{ $extensions->count() }}</div></div>
    </div>

    <div class="grid-2" style="margin-bottom: 18px;">
        <div class="card">
            <h3>Register tenant</h3>
            <form method="POST" action="{{ route('admin.super.platform.tenants.store') }}">
                @csrf
                <label>Organization
                    <select name="organization_id" required>
                        @foreach ($organizations as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
                    </select>
                </label>
                <label>Business name <input name="business_name" required maxlength="255"></label>
                <label>Deployment tier
                    <select name="deployment_tier"><option value="shared">Shared SaaS</option><option value="dedicated">Dedicated</option></select>
                </label>
                <button class="btn" type="submit">Register</button>
            </form>
        </div>
        <div class="card">
            <h3>Issue signed licence</h3>
            <form method="POST" action="{{ route('admin.super.platform.licences.store') }}">
                @csrf
                <label>Organization
                    <select name="organization_id" required>
                        @foreach ($organizations as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
                    </select>
                </label>
                <label>Plan
                    <select name="plan_slug" required>
                        @foreach ($plans as $p)<option value="{{ $p->slug }}">{{ $p->name }} — ₹{{ number_format($p->price) }}/mo</option>@endforeach
                    </select>
                </label>
                <button class="btn" type="submit" @disabled(! $product)>Issue licence</button>
            </form>
        </div>
    </div>

    <div class="card" style="margin-bottom: 18px;">
        <h3>Tenants</h3>
        <table>
            <thead><tr><th>Code</th><th>Business</th><th>Tier</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($tenants as $t)
                <tr><td>{{ $t->tenant_code }}</td><td>{{ $t->business_name }}</td><td>{{ $t->deployment_tier }}</td><td><span class="pill">{{ $t->status }}</span></td></tr>
            @empty
                <tr><td colspan="4">No tenants yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="card" style="margin-bottom: 18px;">
        <h3>Licences</h3>
        <table>
            <thead><tr><th>Key</th><th>Organization</th><th>Ver</th><th>Status</th><th>Valid until</th><th></th></tr></thead>
            <tbody>
            @forelse ($licences as $l)
                <tr>
                    <td>{{ $l->licence_key }}</td>
                    <td>{{ $l->organization?->name }}</td>
                    <td>v{{ $l->licence_version }}</td>
                    <td><span class="pill">{{ $l->status }}</span></td>
                    <td>{{ $l->valid_until?->format('Y-m-d H:i') }}</td>
                    <td>
                        @if ($l->status !== 'revoked')
                            <form method="POST" action="{{ route('admin.super.platform.licences.revoke', $l) }}" style="display:flex;gap:6px;">
                                @csrf
                                <input name="reason" placeholder="Reason" required maxlength="255">
                                <button class="btn btn-secondary" type="submit">Revoke</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">No licences issued.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <h3>Extensions</h3>
        <table>
            <thead><tr><th>Code</th><th>Name</th><th>Runtime</th><th>Status</th><th>Versions</th></tr></thead>
            <tbody>
            @forelse ($extensions as $e)
                <tr><td>{{ $e->extension_code }}</td><td>{{ $e->name }}</td><td>{{ $e->runtime_mode }}</td><td><span class="pill">{{ $e->status }}</span></td><td>{{ $e->versions_count }}</td></tr>
            @empty
                <tr><td colspan="5">No extensions registered.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
