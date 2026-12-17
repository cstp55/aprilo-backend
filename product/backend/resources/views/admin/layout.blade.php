<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', ($shellContext['active_product']['name'] ?? 'Aprilo AI') . ' — Admin Console')</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/aprilo-design-system.css'])
    @stack('styles')
</head>
<body>
@php
    $ctx = $shellContext ?? [];
    $activeProduct = $ctx['active_product'] ?? ['name' => 'Aprilo AI', 'accent' => '#16A765', 'key' => 'aprilo_ai', 'url' => '#'];
    $authorizedProducts = $ctx['authorized_products'] ?? [];
    $breadcrumbs = $ctx['breadcrumbs'] ?? [];
    $quickCreates = $ctx['quick_creates'] ?? [];
    $searchItems = $ctx['search_items'] ?? [];
    $dockItems = $ctx['dock_items'] ?? [];
    $tourSteps = $ctx['tour_steps'] ?? [];
    $tourStorageKey = $ctx['tour_storage_key'] ?? 'aprilo_tour_v1';
    $user = auth()->user();
    $initials = collect(explode(' ', trim((string) ($user->name ?? 'A'))))->filter()->map(fn ($p) => strtoupper(substr($p, 0, 1)))->take(2)->implode('') ?: 'AP';

    $iconSvg = static function (string $name): string {
        return match ($name) {
            'globe' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
            'buildings' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4M9 9h.01M9 13h.01M9 17h.01"/></svg>',
            'users' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            'user' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
            'briefcase' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>',
            'git-branch' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="18" cy="6" r="3"/><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M6 9v6M18 9a9 9 0 0 1-9 9"/></svg>',
            'layers' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
            'calendar' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
            'shield' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            'package' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M16.5 9.4 7.55 4.24M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/></svg>',
            'shopping-bag', 'shopping-cart' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>',
            'chart' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
            'activity' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
            'mail' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>',
            'receipt', 'credit-card' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
            'link' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
            'history' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></svg>',
            'message-circle', 'chat' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
            'life-buoy' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><line x1="4.93" y1="4.93" x2="9.17" y2="9.17"/><line x1="14.83" y1="14.83" x2="19.07" y2="19.07"/><line x1="14.83" y1="9.17" x2="19.07" y2="4.93"/><line x1="4.93" y1="19.07" x2="9.17" y2="14.83"/></svg>',
            'book' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
            'code' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>',
            'alert-triangle' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            'file-text' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
            'home' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
            'key' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3"/></svg>',
            'cpu' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 14h3M1 9h3M1 14h3"/></svg>',
            'dollar-sign' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
            'settings' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
            'bot' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4M8 16h.01M16 16h.01"/></svg>',
            default => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>',
        };
    };
@endphp

<div class="ap-top-progress" id="apTopProgress"></div>
<div class="ap-loader-overlay" id="apLoaderOverlay" role="status" aria-live="polite">
    <div class="ap-loader-card">
        <span class="ap-spinner" aria-hidden="true"></span>
        <div style="min-width: 0;">
            <div class="ap-loader-title" id="apLoaderStatus">Loading workspace...</div>
            <div class="ap-loader-meta">
                <span id="apLoaderSub">Processing request</span>
                <span class="ap-loader-timer" id="apLoaderTimer">0.0s</span>
            </div>
        </div>
    </div>
</div>

<div class="ap-mobile-overlay" id="apMobileOverlay"></div>

<div class="ap-shell">
    <!-- COLLAPSIBLE ICON-FIRST SIDEBAR -->
    <aside class="ap-sidebar" aria-label="Primary navigation">
        <div class="ap-sb-head">
            <a href="{{ $activeProduct['url'] }}" class="ap-brand">
                <span class="ap-brand-logo"><img src="{{ asset('logo.png') }}" alt="Aprilo Logo"></span>
                <span class="ap-brand-text">
                    <div class="ap-brand-name">Aprilo</div>
                    <div class="ap-brand-sub">{{ $ctx['org_name'] ?? 'Enterprise' }}</div>
                </span>
            </a>
            <button type="button" class="ap-collapse-btn" id="apCollapseBtn" title="Collapse / expand sidebar" aria-label="Collapse sidebar">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
            </button>
        </div>

        <nav class="ap-sb-scroll">
            @forelse ($sidebarMenu ?? [] as $group)
                <div class="ap-group">
                    <div class="ap-group-label">{{ $group['header'] }}</div>
                    @foreach ($group['items'] as $item)
                        @php
                            $url = isset($item['route']) && \Illuminate\Support\Facades\Route::has($item['route'])
                                ? route($item['route'], $item['params'] ?? [])
                                : '#';
                        @endphp
                        <a
                            class="ap-nav-item {{ ! empty($item['active']) ? 'active' : '' }}"
                            href="{{ $url }}"
                            title="{{ $item['title'] }}"
                        >
                            <span class="ap-nav-icon">{!! $iconSvg($item['icon'] ?? 'layout-dashboard') !!}</span>
                            <span class="ap-nav-label">{{ $item['title'] }}</span>
                        </a>
                    @endforeach
                </div>
            @empty
                <div class="ap-group">
                    <a class="ap-nav-item active" href="{{ route('admin.dashboard') }}" title="Dashboard">
                        <span class="ap-nav-icon">{!! $iconSvg('layout-dashboard') !!}</span>
                        <span class="ap-nav-label">Dashboard</span>
                    </a>
                </div>
            @endforelse
        </nav>

        <div class="ap-sb-foot">
            @if ($user)
                <div class="ap-sb-org" title="{{ $user->name }} · {{ $ctx['role_label'] ?? '' }}">
                    <span class="ap-avatar">{{ $initials }}</span>
                    <div class="ap-sb-org-meta" style="min-width: 0;">
                        <div class="ap-sb-org-name">{{ $user->name }}</div>
                        <div class="ap-sb-org-role">{{ $ctx['role_label'] ?? 'Admin' }}</div>
                    </div>
                </div>
            @endif
            <form method="POST" action="{{ route('admin.logout') }}" style="margin: 0;">
                @csrf
                <button type="submit" class="ap-signout-btn" title="Sign out">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span class="ap-signout-label">Sign out</span>
                </button>
            </form>
        </div>
    </aside>

    <!-- MAIN COLUMN: COMPACT TOPBAR + WORKSPACE -->
    <div class="ap-main-col">
        <header class="ap-topbar">
            <div class="ap-tb-left">
                <button type="button" class="ap-mobile-toggle" id="apMobileToggle" aria-label="Open menu">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>

                <!-- Multi-Product Switcher -->
                @if (count($authorizedProducts) > 0)
                    <div class="ap-dropdown" id="apProductDropdown">
                        <button type="button" class="ap-switcher-btn" data-dropdown-toggle="apProductDropdown">
                            <span class="ap-prod-dot" style="background: {{ $activeProduct['accent'] ?? '#16A765' }};"></span>
                            <span>{{ $activeProduct['name'] }}</span>
                            @if (count($authorizedProducts) > 1)
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                            @endif
                        </button>
                        @if (count($authorizedProducts) > 1)
                            <div class="ap-menu">
                                <div class="ap-menu-head">Switch Aprilo Product</div>
                                @foreach ($authorizedProducts as $prod)
                                    <a href="{{ $prod['url'] }}" class="ap-menu-item {{ ($prod['key'] ?? '') === ($activeProduct['key'] ?? '') ? 'active' : '' }}">
                                        <span class="ap-prod-dot" style="background: {{ $prod['accent'] }};"></span>
                                        <div>
                                            <div class="ap-mi-title">{{ $prod['name'] }}</div>
                                            <div class="ap-mi-sub">{{ $prod['tagline'] }}</div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                <!-- Breadcrumbs -->
                @if (count($breadcrumbs) > 0)
                    <div class="ap-crumbs" aria-label="Breadcrumb">
                        @foreach ($breadcrumbs as $idx => $crumb)
                            @if ($idx > 0)<span class="ap-crumb-sep">/</span>@endif
                            @if ($idx === count($breadcrumbs) - 1)
                                <span class="ap-crumb-cur">{{ $crumb['label'] }}</span>
                            @elseif (! empty($crumb['url']))
                                <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
                            @else
                                <span>{{ $crumb['label'] }}</span>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="ap-tb-right">
                <!-- Global Command Search (Ctrl+K) -->
                <button type="button" class="ap-search-trigger" id="apSearchTrigger">
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <span class="ap-search-text">Jump to module...</span>
                    </span>
                    <span class="ap-kbd">Ctrl K</span>
                </button>

                <!-- Quick Create -->
                @if (count($quickCreates) > 0)
                    <div class="ap-dropdown" id="apQuickCreateDropdown">
                        <button type="button" class="ap-tb-btn" data-dropdown-toggle="apQuickCreateDropdown">+ Quick</button>
                        <div class="ap-menu ap-menu-right">
                            <div class="ap-menu-head">Quick Actions</div>
                            @foreach ($quickCreates as $qc)
                                <a href="{{ $qc['url'] }}" class="ap-menu-item">
                                    <div>
                                        <div class="ap-mi-title">{{ $qc['label'] }}</div>
                                        <div class="ap-mi-sub">{{ $qc['sub'] }}</div>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- Replay Role-Based Tutorial Button -->
                @if (count($tourSteps) > 0)
                    <button type="button" class="ap-tb-btn" id="apTourReplayBtn" title="Open interactive dashboard tour">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <span>Tour</span>
                    </button>
                @endif

                <!-- Contextual AI Copilot Button -->
                @if (! empty($ctx['can_use_copilot']))
                    <button type="button" class="ap-tb-btn ap-tb-btn-ai" id="apAiToggleBtn">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l2.4 7.2L22 12l-7.6 2.8L12 22l-2.4-7.2L2 12l7.6-2.8z"/></svg>
                        <span>AI Copilot</span>
                    </button>
                @endif
            </div>
        </header>

        <main class="main ap-content">
            @if (session('status'))
                <div class="notice">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="error">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

<!-- FLOATING MACOS-STYLE HORIZONTAL SUB-TASK DOCK -->
@if (count($dockItems) > 0)
    <nav class="ap-dock-wrap" aria-label="Quick module shortcuts">
        <div class="ap-dock">
            @foreach ($dockItems as $di)
                <a
                    href="{{ $di['url'] }}"
                    class="ap-dock-item {{ ! empty($di['active']) ? 'active' : '' }}"
                    data-tooltip="{{ $di['title'] }}"
                    aria-label="{{ $di['title'] }}"
                >
                    {!! $iconSvg($di['icon'] ?? 'layout-dashboard') !!}
                </a>
            @endforeach
            @if (! empty($ctx['can_use_copilot']))
                <span class="ap-dock-sep"></span>
                <button
                    type="button"
                    class="ap-dock-item"
                    style="border: 0; background: rgba(243, 154, 54, 0.22); color: #F39A36; cursor: pointer;"
                    data-tooltip="Aprilo AI Copilot"
                    aria-label="Aprilo AI Copilot"
                    onclick="document.getElementById('apAiToggleBtn')?.click()"
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l2.4 7.2L22 12l-7.6 2.8L12 22l-2.4-7.2L2 12l7.6-2.8z"/></svg>
                </button>
            @endif
        </div>
    </nav>
@endif

<!-- GLOBAL COMMAND SEARCH PALETTE (Ctrl+K) -->
<div class="ap-modal-bg" id="apCmdModal" role="dialog" aria-modal="true" aria-label="Quick navigation search">
    <div class="ap-cmd-box">
        <input type="search" id="apCmdInput" class="ap-cmd-input" placeholder="Search authorized modules, workflows, assets, settings...">
        <div class="ap-cmd-list" id="apCmdList"></div>
    </div>
</div>

<!-- ROLE-BASED INTERACTIVE DASHBOARD TUTORIAL -->
@if (count($tourSteps) > 0)
    <div class="ap-tour-backdrop" id="apTourBackdrop" role="dialog" aria-modal="true" aria-label="Workspace guided tour">
        <div class="ap-tour-card">
            <div class="ap-tour-top">
                <span class="ap-tour-step-pill" id="apTourStepBadge">Step 1 of {{ count($tourSteps) }} · {{ $ctx['role_label'] ?? 'Workspace' }}</span>
                <button type="button" class="ap-tour-skip" id="apTourSkipBtn">Skip tour</button>
            </div>
            <h3 class="ap-tour-title" id="apTourTitle">Welcome to Aprilo</h3>
            <p class="ap-tour-body" id="apTourBody"></p>
            <div class="ap-tour-foot">
                <button type="button" class="btn btn-secondary" id="apTourPrevBtn" style="padding: 6px 13px; font-size: 12px;">Back</button>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="btn btn-secondary" id="apTourSkipBtn2" style="padding: 6px 13px; font-size: 12px;">Don't show again</button>
                    <button type="button" class="btn" id="apTourNextBtn" style="padding: 6px 15px; font-size: 12px;">Next</button>
                </div>
            </div>
        </div>
    </div>
@endif

<!-- CONTEXTUAL AI COPILOT DRAWER -->
@if (! empty($ctx['can_use_copilot']))
    <aside class="ap-ai-drawer" id="apAiDrawer" aria-label="Aprilo AI Copilot">
        <div class="ap-ai-head">
            <div>
                <div style="font-family: 'Outfit', sans-serif; font-weight: 700; font-size: 15px; color: var(--aprilo-navy);">Aprilo AI Copilot</div>
                <div style="font-size: 11.5px; color: var(--aprilo-muted);">{{ $activeProduct['name'] }} · {{ $ctx['role_label'] }}</div>
            </div>
            <button type="button" class="ap-tb-btn" id="apAiCloseBtn" style="padding: 4px 9px;">Close</button>
        </div>
        <div class="ap-ai-body" id="apAiMessages">
            <div class="ap-ai-msg bot">Ask me about your {{ $ctx['org_name'] }} workspace — e.g. "Show pending leave approvals", "How many assets are in stock?", or "Summarize hiring pipeline". I only access records permitted for your role.</div>
        </div>
        <form class="ap-ai-foot" id="apAiForm">
            <input type="text" id="apAiInput" placeholder="Ask Aprilo AI Copilot..." required>
            <button type="submit" class="btn">Ask</button>
        </form>
    </aside>
@endif

<script>
(function () {
    const body = document.body;
    const collapseBtn = document.getElementById('apCollapseBtn');
    const mobileToggle = document.getElementById('apMobileToggle');
    const mobileOverlay = document.getElementById('apMobileOverlay');

    if (localStorage.getItem('aprilo_sidebar_collapsed') === '1') {
        body.classList.add('ap-sidebar-collapsed');
    }
    collapseBtn?.addEventListener('click', () => {
        body.classList.toggle('ap-sidebar-collapsed');
        localStorage.setItem('aprilo_sidebar_collapsed', body.classList.contains('ap-sidebar-collapsed') ? '1' : '0');
    });

    const closeMobile = () => body.classList.remove('ap-mobile-open');
    mobileToggle?.addEventListener('click', () => body.classList.toggle('ap-mobile-open'));
    mobileOverlay?.addEventListener('click', closeMobile);

    // Dropdown toggles (Product Switcher & Quick Create)
    document.querySelectorAll('[data-dropdown-toggle]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const id = btn.getAttribute('data-dropdown-toggle');
            document.querySelectorAll('.ap-dropdown').forEach((d) => {
                if (d.id !== id) d.classList.remove('open');
            });
            document.getElementById(id)?.classList.toggle('open');
        });
    });
    document.addEventListener('click', () => {
        document.querySelectorAll('.ap-dropdown.open').forEach((d) => d.classList.remove('open'));
    });

    // Global Command Search (Ctrl+K)
    const searchItems = @json($searchItems);
    const cmdModal = document.getElementById('apCmdModal');
    const cmdInput = document.getElementById('apCmdInput');
    const cmdList = document.getElementById('apCmdList');
    const renderCmd = (q = '') => {
        if (!cmdList) return;
        const term = q.trim().toLowerCase();
        const filtered = searchItems.filter((it) => !term || it.title.toLowerCase().includes(term) || it.group.toLowerCase().includes(term));
        cmdList.innerHTML = filtered.length
            ? filtered.slice(0, 14).map((it) => `<a class="ap-cmd-item" href="${it.url}"><strong>${it.title}</strong><span class="ap-cmd-group">${it.group}</span></a>`).join('')
            : '<div style="padding:18px;text-align:center;color:#75847D;font-size:13px;">No matching modules for your permissions.</div>';
    };
    const openCmd = () => {
        cmdModal?.classList.add('open');
        if (cmdInput) { cmdInput.value = ''; cmdInput.focus(); }
        renderCmd('');
    };
    const closeCmd = () => cmdModal?.classList.remove('open');
    document.getElementById('apSearchTrigger')?.addEventListener('click', openCmd);
    cmdModal?.addEventListener('click', (e) => { if (e.target === cmdModal) closeCmd(); });
    cmdInput?.addEventListener('input', (e) => renderCmd(e.target.value));
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openCmd(); }
        if (e.key === 'Escape') {
            closeCmd();
            closeMobile();
            document.getElementById('apAiDrawer')?.classList.remove('open');
            document.querySelectorAll('.ap-drawer-bg.open').forEach((d) => d.classList.remove('open'));
        }
    });

    // Global Slide-Over Drawer triggers
    document.querySelectorAll('[data-drawer-open]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-drawer-open');
            document.getElementById(id)?.classList.add('open');
        });
    });
    document.querySelectorAll('[data-drawer-close]').forEach((btn) => {
        btn.addEventListener('click', () => {
            btn.closest('.ap-drawer-bg')?.classList.remove('open');
        });
    });
    document.querySelectorAll('.ap-drawer-bg').forEach((bg) => {
        bg.addEventListener('click', (e) => { if (e.target === bg) bg.classList.remove('open'); });
    });

    // Reusable Rich Enterprise DataTable (Search + Filter + Sort + Pagination)
    document.querySelectorAll('[data-aprilo-table]').forEach((wrapper) => {
        const table = wrapper.querySelector('table');
        const tbody = table?.querySelector('tbody');
        if (!tbody) return;
        const allRows = Array.from(tbody.querySelectorAll('tr[data-row]'));
        const searchInput = wrapper.querySelector('[data-dt-search]');
        const filterSelects = Array.from(wrapper.querySelectorAll('[data-dt-filter]'));
        const perPageSelect = wrapper.querySelector('[data-dt-per-page]');
        const infoEl = wrapper.querySelector('[data-dt-info]');
        const prevBtn = wrapper.querySelector('[data-dt-prev]');
        const nextBtn = wrapper.querySelector('[data-dt-next]');
        const pageNumEl = wrapper.querySelector('[data-dt-page]');
        const headers = Array.from(table.querySelectorAll('thead th[data-sort]'));

        let page = 1;
        let sortCol = null;
        let sortDir = 'asc';

        const render = () => {
            const q = (searchInput?.value || '').trim().toLowerCase();
            const perPage = parseInt(perPageSelect?.value || '10', 10);

            let filtered = allRows.filter((row) => {
                if (q && !row.textContent.toLowerCase().includes(q)) return false;
                for (const sel of filterSelects) {
                    const attr = sel.getAttribute('data-dt-filter');
                    const val = sel.value;
                    if (val && val !== 'all') {
                        const rowVal = (row.getAttribute('data-' + attr) || '').toLowerCase();
                        if (rowVal !== val.toLowerCase()) return false;
                    }
                }
                return true;
            });

            if (sortCol !== null) {
                filtered.sort((a, b) => {
                    const cellA = a.children[sortCol]?.getAttribute('data-val') ?? a.children[sortCol]?.textContent.trim() ?? '';
                    const cellB = b.children[sortCol]?.getAttribute('data-val') ?? b.children[sortCol]?.textContent.trim() ?? '';
                    const numA = parseFloat(cellA);
                    const numB = parseFloat(cellB);
                    const cmp = (!isNaN(numA) && !isNaN(numB) && String(numA) === cellA.replace(/[^0-9.\-]/g, ''))
                        ? numA - numB
                        : cellA.localeCompare(cellB, undefined, { numeric: true, sensitivity: 'base' });
                    return sortDir === 'asc' ? cmp : -cmp;
                });
            }

            const total = filtered.length;
            const totalPages = Math.max(1, Math.ceil(total / perPage));
            if (page > totalPages) page = totalPages;
            const start = (page - 1) * perPage;
            const visible = new Set(filtered.slice(start, start + perPage));

            allRows.forEach((r) => { r.style.display = 'none'; });
            filtered.slice(start, start + perPage).forEach((r) => {
                tbody.appendChild(r);
                r.style.display = '';
            });

            const emptyRow = tbody.querySelector('tr[data-empty]');
            if (emptyRow) emptyRow.style.display = total === 0 ? '' : 'none';

            if (infoEl) infoEl.textContent = total === 0 ? '0 results' : `Showing ${start + 1}–${Math.min(start + perPage, total)} of ${total}`;
            if (pageNumEl) pageNumEl.textContent = `Page ${page} / ${totalPages}`;
            if (prevBtn) prevBtn.disabled = page <= 1;
            if (nextBtn) nextBtn.disabled = page >= totalPages;
        };

        searchInput?.addEventListener('input', () => { page = 1; render(); });
        filterSelects.forEach((s) => s.addEventListener('change', () => { page = 1; render(); }));
        perPageSelect?.addEventListener('change', () => { page = 1; render(); });
        prevBtn?.addEventListener('click', () => { if (page > 1) { page--; render(); } });
        nextBtn?.addEventListener('click', () => { page++; render(); });

        headers.forEach((th) => {
            th.addEventListener('click', () => {
                const idx = Array.from(th.parentNode.children).indexOf(th);
                if (sortCol === idx) {
                    sortDir = sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    sortCol = idx;
                    sortDir = 'asc';
                }
                headers.forEach((h) => h.setAttribute('data-sort', ''));
                th.setAttribute('data-sort', sortDir);
                render();
            });
        });

        render();
    });

    // Global Navigation & Form Submit Loading Overlay with Status + Live Elapsed Timer
    const topBar = document.getElementById('apTopProgress');
    const loaderOverlay = document.getElementById('apLoaderOverlay');
    const loaderStatus = document.getElementById('apLoaderStatus');
    const loaderSub = document.getElementById('apLoaderSub');
    const loaderTimer = document.getElementById('apLoaderTimer');
    let loaderInterval = null;
    let loaderDelay = null;

    const hideLoader = () => {
        clearTimeout(loaderDelay);
        clearInterval(loaderInterval);
        topBar?.classList.remove('active');
        loaderOverlay?.classList.remove('open');
    };

    const showLoader = (statusText, subText = 'Waiting for server response...') => {
        clearTimeout(loaderDelay);
        clearInterval(loaderInterval);
        const started = performance.now();
        if (loaderStatus) loaderStatus.textContent = statusText || 'Loading...';
        if (loaderSub) loaderSub.textContent = subText;
        if (loaderTimer) loaderTimer.textContent = '0.0s';
        topBar?.classList.add('active');

        loaderDelay = setTimeout(() => {
            loaderOverlay?.classList.add('open');
            loaderInterval = setInterval(() => {
                const secs = ((performance.now() - started) / 1000).toFixed(1);
                if (loaderTimer) loaderTimer.textContent = secs + 's';
            }, 100);
        }, 120);
    };

    window.addEventListener('pageshow', hideLoader);

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[href]');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank' || link.hasAttribute('download') || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) {
            return;
        }
        const label = (link.getAttribute('data-loading-label') || link.getAttribute('data-tooltip') || link.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 48);
        showLoader(label ? `Opening ${label}...` : 'Navigating...', `GET ${href.replace(window.location.origin, '')}`);
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || form.id === 'apAiForm') return;
        const btn = form.querySelector('button[type="submit"], input[type="submit"]');
        const label = (btn?.textContent || btn?.value || 'Submitting request').trim().replace(/\s+/g, ' ').slice(0, 48);
        showLoader(`${label}...`, 'Saving changes securely');
    });

    // Role-Based Interactive Dashboard Tour (with Skip & Replay)
    const tourSteps = @json($tourSteps);
    const tourKey = @json($tourStorageKey);
    const tourBackdrop = document.getElementById('apTourBackdrop');
    const tourTitle = document.getElementById('apTourTitle');
    const tourBody = document.getElementById('apTourBody');
    const tourBadge = document.getElementById('apTourStepBadge');
    const tourPrev = document.getElementById('apTourPrevBtn');
    const tourNext = document.getElementById('apTourNextBtn');
    let tourIdx = 0;
    let highlightedEl = null;

    const clearHighlight = () => {
        if (highlightedEl) {
            highlightedEl.classList.remove('ap-tour-highlight');
            highlightedEl = null;
        }
    };
    const renderTourStep = () => {
        clearHighlight();
        const step = tourSteps[tourIdx];
        if (!step) return;
        if (tourBadge) tourBadge.textContent = `Step ${tourIdx + 1} of ${tourSteps.length}`;
        if (tourTitle) tourTitle.textContent = step.title;
        if (tourBody) tourBody.textContent = step.body;
        if (tourPrev) tourPrev.disabled = tourIdx === 0;
        if (tourNext) tourNext.textContent = tourIdx === tourSteps.length - 1 ? 'Finish' : 'Next';
        const target = step.target ? document.querySelector(step.target) : null;
        if (target) {
            highlightedEl = target;
            target.classList.add('ap-tour-highlight');
        }
    };
    const closeTour = (persist = true) => {
        clearHighlight();
        tourBackdrop?.classList.remove('open');
        if (persist) localStorage.setItem(tourKey, 'done');
    };
    const startTour = () => {
        if (!tourSteps.length || !tourBackdrop) return;
        tourIdx = 0;
        tourBackdrop.classList.add('open');
        renderTourStep();
    };

    document.getElementById('apTourReplayBtn')?.addEventListener('click', startTour);
    document.getElementById('apTourSkipBtn')?.addEventListener('click', () => closeTour(true));
    document.getElementById('apTourSkipBtn2')?.addEventListener('click', () => closeTour(true));
    tourPrev?.addEventListener('click', () => { if (tourIdx > 0) { tourIdx--; renderTourStep(); } });
    tourNext?.addEventListener('click', () => {
        if (tourIdx < tourSteps.length - 1) { tourIdx++; renderTourStep(); }
        else { closeTour(true); }
    });
    if (tourSteps.length > 0 && !localStorage.getItem(tourKey)) {
        setTimeout(startTour, 600);
    }

    // Contextual AI Copilot Drawer
    const aiDrawer = document.getElementById('apAiDrawer');
    const aiForm = document.getElementById('apAiForm');
    const aiInput = document.getElementById('apAiInput');
    const aiMessages = document.getElementById('apAiMessages');
    const copilotEndpoint = @json($ctx['copilot_endpoint'] ?? null);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    document.getElementById('apAiToggleBtn')?.addEventListener('click', () => {
        aiDrawer?.classList.toggle('open');
        aiInput?.focus();
    });
    document.getElementById('apAiCloseBtn')?.addEventListener('click', () => aiDrawer?.classList.remove('open'));

    aiForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!copilotEndpoint || !aiInput?.value.trim()) return;
        const prompt = aiInput.value.trim();
        aiInput.value = '';
        const uDiv = document.createElement('div');
        uDiv.className = 'ap-ai-msg user';
        uDiv.textContent = prompt;
        aiMessages.appendChild(uDiv);

        const bDiv = document.createElement('div');
        bDiv.className = 'ap-ai-msg bot';
        bDiv.textContent = 'Analyzing workspace data...';
        aiMessages.appendChild(bDiv);
        aiMessages.scrollTop = aiMessages.scrollHeight;

        try {
            const res = await fetch(copilotEndpoint, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ question: prompt }),
            });
            const data = await res.json().catch(() => ({}));
            bDiv.textContent = data.answer || data.message || 'Unable to answer right now.';
        } catch {
            bDiv.textContent = 'Network error reaching Aprilo AI Copilot.';
        }
        aiMessages.scrollTop = aiMessages.scrollHeight;
    });

    // Zero-overhead passive pointer spotlight for cards & panels across the project
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        let rafPending = false;
        let lastEvt = null;
        document.addEventListener('pointermove', (e) => {
            const target = e.target?.closest?.('.kpi-card, .ap-kpi-card, .panel, .ap-card');
            if (!target) return;
            lastEvt = { target, x: e.clientX, y: e.clientY };
            if (rafPending) return;
            rafPending = true;
            requestAnimationFrame(() => {
                rafPending = false;
                if (!lastEvt || !lastEvt.target.isConnected) return;
                const rect = lastEvt.target.getBoundingClientRect();
                lastEvt.target.style.setProperty('--ap-mx', (lastEvt.x - rect.left) + 'px');
                lastEvt.target.style.setProperty('--ap-my', (lastEvt.y - rect.top) + 'px');
            });
        }, { passive: true });
    }
})();
</script>
@stack('scripts')
</body>
</html>
