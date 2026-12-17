@php
    $orgTabs = [
        [
            'key' => 'profile',
            'label' => 'Profile & Licenses',
            'url' => route('admin.super.organizations.show', $organization),
            'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4"/></svg>',
        ],
        [
            'key' => 'subscriptions',
            'label' => 'Subscriptions & Access',
            'url' => route('admin.super.organizations.subscriptions', $organization),
            'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
        ],
        [
            'key' => 'knowledge',
            'label' => 'Knowledge Base',
            'url' => route('admin.super.organizations.knowledge', $organization),
            'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
        ],
        [
            'key' => 'widget',
            'label' => 'Widget & AI Agent',
            'url' => route('admin.super.organizations.widget', $organization),
            'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/></svg>',
        ],
        [
            'key' => 'monitoring',
            'label' => 'Chat & Token Usage',
            'url' => route('admin.super.organizations.monitoring', $organization),
            'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
        ],
    ];
@endphp

<div class="ap-org-header">
    <div class="ap-org-header-top">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <a href="{{ route('admin.super.organizations') }}" class="help" style="font-weight: 600; color: var(--aprilo-green-deep);" data-loading-label="Organizations Directory">← All Organizations</a>
                <span style="color: #cbd5cf;">/</span>
                <span class="pill" style="background: {{ ($organization->status ?? 'active') === 'active' ? '#ECF8F2' : '#FEF5E7' }}; color: {{ ($organization->status ?? 'active') === 'active' ? '#087D4A' : '#9A5308' }}; text-transform: capitalize;">
                    {{ $organization->status ?? 'active' }}
                </span>
            </div>
            <h1 style="margin: 4px 0 2px; font-size: 22px;">{{ $organization->name }}</h1>
            <div class="help" style="font-family: monospace; font-size: 11.5px;">Tenant ID: {{ $organization->id }}</div>
        </div>
        @if (! empty($rightActionHtml))
            <div>{!! $rightActionHtml !!}</div>
        @endif
    </div>

    <nav class="ap-org-tabs" role="tablist" aria-label="Organization workspace tabs">
        @foreach ($orgTabs as $tab)
            <a
                href="{{ $tab['url'] }}"
                role="tab"
                aria-selected="{{ ($activeTab ?? '') === $tab['key'] ? 'true' : 'false' }}"
                class="ap-org-tab {{ ($activeTab ?? '') === $tab['key'] ? 'active' : '' }}"
                data-loading-label="{{ $tab['label'] }} · {{ $organization->name }}"
            >
                <span style="display: inline-flex; align-items: center; color: {{ ($activeTab ?? '') === $tab['key'] ? 'var(--aprilo-green)' : 'currentColor' }};">{!! $tab['icon'] !!}</span>
                <span>{{ $tab['label'] }}</span>
            </a>
        @endforeach
    </nav>
</div>
