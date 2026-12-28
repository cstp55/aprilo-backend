@extends('admin.layout')

@section('title', 'Super Admin Global Control — Aprilo')

@section('content')
    @php
        $hour = (int) now()->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $firstName = explode(' ', trim((string) (auth()->user()->name ?? 'Admin')))[0];
        $totalHandled = max(1, $resolvedByAi + $resolvedByAgent + $openEscalations);
        $aiPct = (int) round(($resolvedByAi / $totalHandled) * 100);
        $agentPct = (int) round(($resolvedByAgent / $totalHandled) * 100);
        $escPct = (int) round(($openEscalations / $totalHandled) * 100);
    @endphp

    <!-- Greeting & Live Action Strip -->
    <div class="ap-bento-top">
        <div>
            <h1 class="ap-greeting">{{ $greeting }}, {{ $firstName }}</h1>
            <p class="ap-greeting-sub">
                {{ now()->format('l, j F Y') }} · {{ $orgCount }} organizations, {{ $totalUsers }} users, {{ $openCampaignLeadsCount ?? 0 }} open campaign/demo lead(s), and {{ $newHrDemoCount }} new HR demo request(s).
            </p>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <span class="pill" style="background: #ECF8F2; color: #087D4A; border: 1px solid #cdebd9;">
                <span style="width: 7px; height: 7px; border-radius: 50%; background: #16A765; display: inline-block;"></span>
                Live
            </span>
            <a href="{{ route('admin.super.products') }}" class="btn btn-secondary">Products &amp; Permissions</a>
            <a href="{{ route('admin.super.organizations') }}" class="btn">Organizations</a>
        </div>
    </div>

    <!-- ROW 1: 4-COLUMN MACOS BENTO KPI STRIP -->
    <div class="ap-kpi-strip">
        <!-- Revenue Card with Inline Sparkline Bars -->
        <div class="ap-kpi-card">
            <div class="ap-kpi-top">
                <div>
                    <div class="ap-kpi-lbl">Gross Revenue · Paid Invoices</div>
                    <div class="ap-kpi-val" style="margin-top: 4px;">${{ number_format($totalRevenue, 2) }}</div>
                </div>
                <svg width="118" height="36" viewBox="0 0 118 36" aria-hidden="true" style="flex-shrink: 0;">
                    @foreach ([12,18,14,24,20,28,22,30,19,26,34,25,31,36,28] as $i => $h)
                        <rect x="{{ $i * 8 }}" y="{{ 36 - $h }}" width="4.5" height="{{ $h }}" rx="2" fill="{{ $i >= 11 ? '#16A765' : '#172A35' }}" opacity="{{ $i >= 11 ? '0.95' : '0.32' }}" />
                    @endforeach
                </svg>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 8px; font-size: 11.5px; color: var(--aprilo-green-deep); font-weight: 600;">
                <span>Platform billing ledger</span>
                <span>{{ $orgCount }} tenants</span>
            </div>
        </div>

        <!-- Organizations -->
        <div class="ap-kpi-card">
            <div class="ap-kpi-top">
                <span class="ap-kpi-icon">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 9h6M9 13h6M9 17h4"/></svg>
                </span>
                <span class="ap-kpi-tag">{{ $whatsappOrganizations }} WhatsApp</span>
            </div>
            <div>
                <div class="ap-kpi-val">{{ $orgCount }}</div>
                <div class="ap-kpi-lbl">Total Organizations</div>
            </div>
        </div>

        <!-- Total Users (Soft Amber Tint) -->
        <div class="ap-kpi-card ap-kpi-tint-amber">
            <div class="ap-kpi-top">
                <span class="ap-kpi-icon">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="ap-kpi-tag">{{ $agentCount }} agents · {{ $activeAgentCount }} active</span>
            </div>
            <div>
                <div class="ap-kpi-val">{{ $totalUsers }}</div>
                <div class="ap-kpi-lbl">Total Platform Users</div>
            </div>
        </div>

        <!-- Chat Requests (Soft Aprilo Green Tint) -->
        <div class="ap-kpi-card ap-kpi-tint-green">
            <div class="ap-kpi-top">
                <span class="ap-kpi-icon">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </span>
                <span class="ap-kpi-tag">{{ $openEscalations }} escalations</span>
            </div>
            <div>
                <div class="ap-kpi-val">{{ $totalQuestions }}</div>
                <div class="ap-kpi-lbl">Chat Requests Processed</div>
            </div>
        </div>
    </div>

    <!-- ROW 2: ASYMMETRIC BENTO ANALYTICS (LEFT SEGMENTED CHARTS + RIGHT FUNNEL & FEED) -->
    <div class="ap-bento-main">
        <!-- Left Panel: Segmented Horizontal Tab Analytics -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
                <div>
                    <h2 style="font-size: 16.5px; margin: 0;">Platform Intelligence</h2>
                    <p class="help" style="margin: 2px 0 0;">Switch views cleanly across tenant analytics, revenue, platform mix, and live Firestore telemetry.</p>
                </div>
                <div class="ap-seg-bar" role="tablist">
                    <button type="button" class="ap-seg-btn active" data-chart-tab="orgs">Organizations</button>
                    <button type="button" class="ap-seg-btn" data-chart-tab="revenue">Revenue</button>
                    <button type="button" class="ap-seg-btn" data-chart-tab="mix">Platform Mix</button>
                    <button type="button" class="ap-seg-btn" data-chart-tab="analytics">HR &amp; Growth Analytics</button>
                    <button type="button" class="ap-seg-btn" data-chart-tab="firestore">Firestore Live</button>
                </div>
            </div>

            <div class="ap-chart-pane" id="pane-orgs" style="height: 295px;">
                <canvas id="organizationChart" aria-label="Organization chat and user analytics"></canvas>
            </div>
            <div class="ap-chart-pane" id="pane-revenue" style="height: 295px; display: none;">
                <canvas id="revenueChart" aria-label="Revenue by organization"></canvas>
            </div>
            <div class="ap-chart-pane" id="pane-mix" style="height: 295px; display: none;">
                <canvas id="platformChart" aria-label="Platform user and organization counts"></canvas>
            </div>
            <div class="ap-chart-pane" id="pane-analytics" style="display: none;">
                @php
                    $pa = $platformAnalytics ?? [];
                    $paFunnel = $pa['funnel'] ?? [];
                    $paMax = max(1, ...array_map(fn ($f) => (int) ($f['count'] ?? 0), $paFunnel ?: [['count' => 1]]));
                @endphp
                <div class="grid-4" style="margin-bottom: 14px; gap: 10px;">
                    <div class="summary-item" style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt); border: 1px solid var(--aprilo-border); display: block;">
                        <div class="metric" style="font-size: 20px;">{{ $pa['hr_applications'] ?? 0 }}</div>
                        <div class="label">HR Applications ({{ $pa['career_applications'] ?? 0 }} Career)</div>
                    </div>
                    <div class="summary-item" style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt); border: 1px solid var(--aprilo-border); display: block;">
                        <div class="metric" style="font-size: 20px;">{{ $pa['hr_interviews'] ?? 0 }}</div>
                        <div class="label">Interviews Scheduled</div>
                    </div>
                    <div class="summary-item" style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt); border: 1px solid var(--aprilo-border); display: block;">
                        <div class="metric" style="font-size: 20px;">{{ $pa['active_workflows'] ?? 0 }}</div>
                        <div class="label">Active HR Workflows</div>
                    </div>
                    <div class="summary-item" style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt); border: 1px solid var(--aprilo-border); display: block;">
                        <div class="metric" style="font-size: 20px;">{{ $pa['paid_invoices'] ?? 0 }}</div>
                        <div class="label">Paid Platform Invoices</div>
                    </div>
                </div>
                <div style="display: flex; flex-direction: column; gap: 7px;">
                    @foreach ($paFunnel as $stage)
                        @php $pct = (int) round(((int) ($stage['count'] ?? 0) / $paMax) * 100); @endphp
                        <div class="ap-funnel-row">
                            <span>{{ $stage['label'] }}</span>
                            <div class="ap-funnel-track">
                                <div class="ap-funnel-fill" style="width: {{ max($stage['count'] > 0 ? 6 : 0, $pct) }}%; background: {{ $stage['color'] }};"></div>
                            </div>
                            <strong style="text-align: right; font-variant-numeric: tabular-nums;">{{ $stage['count'] }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="ap-chart-pane" id="pane-firestore" style="display: none;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                    <span id="firebaseStatus" class="pill" style="background: #FEF5E7; color: #9a5308;">Connecting to Firestore...</span>
                    <a href="{{ route('admin.super.monitoring') }}" class="btn btn-secondary" style="padding: 5px 11px; font-size: 12px;">Full Monitoring Board</a>
                </div>
                <div class="grid-4" style="margin-bottom: 12px;">
                    <div style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt);"><div id="firebaseConversations" class="metric" style="font-size: 20px;">--</div><div class="label">Conversations</div></div>
                    <div style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt);"><div id="firebaseMessages" class="metric" style="font-size: 20px;">--</div><div class="label">Messages</div></div>
                    <div style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt);"><div id="firebaseWhatsApp" class="metric" style="font-size: 20px;">--</div><div class="label">AI Resolved</div></div>
                    <div style="padding: 10px 12px; border-radius: 10px; background: var(--aprilo-surface-alt);"><div id="firebaseActive" class="metric" style="font-size: 20px;">--</div><div class="label">Active / Open</div></div>
                </div>
                <div style="height: 195px;"><canvas id="channelChart" aria-label="Firebase conversation channels"></canvas></div>
            </div>
        </div>

        <!-- Right Column: Resolution Funnel + HR Demo Requests Feed -->
        <div style="display: flex; flex-direction: column; gap: 14px;">
            <!-- Resolution Funnel Card -->
            <div class="card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <h2 style="font-size: 15.5px; margin: 0;">Resolution Funnel</h2>
                    <span class="help">AI vs Human</span>
                </div>
                <div class="ap-funnel-row">
                    <span>AI Resolved</span>
                    <div class="ap-funnel-track"><div class="ap-funnel-fill" style="width: {{ $aiPct }}%; background: #16A765;"></div></div>
                    <strong style="text-align: right; font-variant-numeric: tabular-nums;">{{ $resolvedByAi }}</strong>
                </div>
                <div class="ap-funnel-row">
                    <span>Agent Resolved</span>
                    <div class="ap-funnel-track"><div class="ap-funnel-fill" style="width: {{ $agentPct }}%; background: #172A35;"></div></div>
                    <strong style="text-align: right; font-variant-numeric: tabular-nums;">{{ $resolvedByAgent }}</strong>
                </div>
                <div class="ap-funnel-row">
                    <span>Open Escalations</span>
                    <div class="ap-funnel-track"><div class="ap-funnel-fill" style="width: {{ $escPct }}%; background: #F39A36;"></div></div>
                    <strong style="text-align: right; font-variant-numeric: tabular-nums;">{{ $openEscalations }}</strong>
                </div>
                <div style="margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--aprilo-border); display: flex; justify-content: space-between; font-size: 12px; color: var(--aprilo-muted);">
                    <span>AI Automation Rate</span>
                    <strong style="color: var(--aprilo-green-deep);">{{ $aiPct }}%</strong>
                </div>
            </div>

            <!-- Live HR Demo Requests Feed -->
            <div class="card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <div>
                        <h2 style="font-size: 15.5px; margin: 0;">HR Demo Requests</h2>
                        <span class="help">{{ $hrDemoRequests->count() }} total bookings</span>
                    </div>
                    <span class="pill" style="background: #ECF8F2; color: #087D4A;">{{ $newHrDemoCount }} New</span>
                </div>

                @if ($hrDemoRequests->isEmpty())
                    <p class="help" style="margin: 6px 0 0;">No HR demo requests submitted yet.</p>
                @else
                    <div style="display: flex; flex-direction: column; gap: 8px; max-height: 220px; overflow-y: auto;">
                        @foreach ($hrDemoRequests->take(6) as $dr)
                            <div style="padding: 9px 11px; border-radius: 10px; background: var(--aprilo-surface-alt); border: 1px solid var(--aprilo-border); display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <div style="min-width: 0;">
                                    <div style="font-weight: 600; font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $dr->full_name }} · {{ $dr->organization_name }}</div>
                                    <div style="font-size: 11.5px; color: var(--aprilo-muted);">{{ $dr->work_email }} · {{ $dr->demo_scheduled_at?->format('d M, h:i A') ?? 'TBD' }}</div>
                                </div>
                                <form method="POST" action="{{ route('admin.super.hr-demo-requests.update', $dr) }}" style="display: flex; gap: 5px; align-items: center; flex-shrink: 0;">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status" style="padding: 4px 7px; border-radius: 7px; border: 1px solid var(--aprilo-border); font-size: 11.5px; background: #fff;">
                                        <option value="new" @selected($dr->status === 'new')>New</option>
                                        <option value="scheduled" @selected($dr->status === 'scheduled')>Scheduled</option>
                                        <option value="completed" @selected($dr->status === 'completed')>Completed</option>
                                        <option value="cancelled" @selected($dr->status === 'cancelled')>Cancelled</option>
                                    </select>
                                    <button type="submit" class="btn" style="padding: 4px 9px; font-size: 11.5px;">Save</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- ROW 2.5: WEBSITE & CAMPAIGN DEMO LEADS MONITOR (FIRESTORE `leads` + MYSQL DB) -->
    <div class="card" style="margin-bottom: 18px;">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px;">
            <div>
                <h2 style="font-size: 16.5px; margin: 0;">Website &amp; Campaign Demo Inquiries (Firestore + DB)</h2>
                <p class="help" style="margin: 2px 0 0;">Live leads from <code>/contact</code>, Christmas 6-Months-Free popup, Book Consultation, Aprilo POS, TradeFlow &amp; HR pages.</p>
            </div>
            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <span class="pill" style="background: #FEF5E7; color: #9A5308; font-weight: 600;">{{ $openCampaignLeadsCount ?? 0 }} Open Leads</span>
                <a href="https://apriloinfotech.com/demo-env" target="_blank" rel="noopener" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">Open Live Demo Env ↗</a>
                <a href="{{ route('admin.super.dashboard', ['sync_leads' => 1]) }}" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">Sync Firestore Leads</a>
                <a href="{{ route('admin.super.whatsapp-campaigns') }}" class="btn" style="padding: 6px 12px; font-size: 12px;">Campaigns &amp; Leads Hub</a>
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Lead &amp; Business</th>
                        <th>Connect ASAP &amp; Give Demo</th>
                        <th>Product &amp; Operation</th>
                        <th>How They Found Us</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse (($campaignLeads ?? collect()) as $lead)
                        @php
                            $meta = is_array($lead->metadata ?? null) ? $lead->metadata : [];
                            $operating = $meta['current_operation'] ?? '—';
                            $scale = $meta['operation_scale'] ?? '';
                            $offer = $meta['campaign_offer'] ?? ($lead->last_campaign_name ?? '');
                            $src = $meta['source'] ?? 'Website';
                            $howFound = $meta['how_found'] ?? $src;
                            $countryDevice = trim(($meta['visitor_country'] ?? '') . (! empty($meta['device_type']) ? ' · ' . $meta['device_type'] : ''));
                            $demoSlot = $meta['preferred_demo_datetime'] ?? '';
                            $waPhone = preg_replace('/\D+/', '', (string) ($lead->phone ?? ''));
                            $prodLower = strtolower((string) ($lead->target_product ?? ''));
                            $demoSlug = str_contains($prodLower, 'pos') ? 'aprilo-pos' : (str_contains($prodLower, 'trade') ? 'tradeflow' : (str_contains($prodLower, 'magento') ? 'magento-2' : (str_contains($prodLower, 'hr') ? 'aprilo-hr' : (str_contains($prodLower, 'ai') || str_contains($prodLower, 'chat') ? 'aprilo-chatbot' : 'own-brand-ecommerce-app'))));
                            $demoClient = $lead->company_name ?: $lead->name;
                            $demoEnvUrl = $meta['demo_env_url'] ?? ('https://apriloinfotech.com/demo-env?product=' . urlencode($demoSlug) . '&client=' . urlencode((string) $demoClient) . '&offer=6m-free');
                            $fastWaUrl = $meta['fast_whatsapp_url'] ?? ($waPhone ? ('https://wa.me/' . $waPhone . '?text=' . urlencode("Hi {$lead->name}, this is Aprilo Infotech regarding your {$lead->target_product} inquiry. Try your personalized interactive demo right here: {$demoEnvUrl}")) : '');
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $lead->name }}</strong>
                                <div style="font-size: 11.5px; color: var(--aprilo-muted);">
                                    {{ $lead->company_name ?: 'Individual / Startup' }}
                                    · {{ $lead->created_at?->diffForHumans() }}
                                </div>
                                @if ($lead->email)
                                    <div style="font-size: 11px; color: var(--aprilo-muted);">{{ $lead->email }}</div>
                                @endif
                            </td>
                            <td>
                                <div style="display: flex; flex-wrap: wrap; gap: 5px; align-items: center;">
                                    @if ($fastWaUrl)
                                        <a href="{{ $fastWaUrl }}" target="_blank" rel="noopener" class="pill" style="background: #ECF8F2; color: #087D4A; font-weight: 700; text-decoration: none; font-size: 11px;">
                                            💬 WhatsApp + Send Demo
                                        </a>
                                    @endif
                                    <a href="{{ $demoEnvUrl }}" target="_blank" rel="noopener" class="pill" style="background: #FEF3C7; color: #92400E; font-weight: 700; text-decoration: none; font-size: 11px;">
                                        🖥️ Demo Env ↗
                                    </a>
                                </div>
                                @if ($waPhone)
                                    <div style="font-size: 11px; color: var(--aprilo-muted); margin-top: 3px;">
                                        <a href="tel:+{{ $waPhone }}" style="color: inherit;">📞 +{{ $waPhone }}</a>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="pill" style="background: #ECF8F2; color: #087D4A; font-weight: 600;">
                                    {{ $lead->target_product ?: 'General Demo' }}
                                </span>
                                <div style="font-size: 11.5px; margin-top: 3px;">{{ $operating }}{{ $scale ? " ({$scale})" : '' }}</div>
                                @if ($demoSlot)
                                    <div style="font-size: 11px; color: var(--aprilo-muted);">Slot: {{ $demoSlot }}</div>
                                @endif
                            </td>
                            <td style="font-size: 12px; max-width: 230px;">
                                <div style="font-weight: 600; color: var(--aprilo-navy);">{{ $howFound }}</div>
                                @if ($countryDevice)
                                    <div style="font-size: 11px; color: var(--aprilo-muted);">{{ $countryDevice }}</div>
                                @endif
                                @if (str_contains(strtolower((string) $offer), '6 month') || str_contains(strtolower((string) $offer), 'christmas'))
                                    <span class="pill" style="background: #FEF3C7; color: #92400E; font-weight: 600; font-size: 10.5px; margin-top: 3px;">🎄 6 Months Free</span>
                                @endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('admin.super.marketing.leads.status', $lead) }}" style="display: flex; gap: 5px; align-items: center;">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status" style="padding: 4px 7px; border-radius: 7px; border: 1px solid var(--aprilo-border); font-size: 11.5px; background: #fff;">
                                        <option value="lead" @selected($lead->status === 'lead')>Open Lead</option>
                                        <option value="converted" @selected($lead->status === 'converted')>Converted</option>
                                        <option value="lost" @selected($lead->status === 'lost')>Lost</option>
                                    </select>
                                    <button type="submit" class="btn" style="padding: 4px 9px; font-size: 11.5px;">Save</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="help">No campaign leads captured yet. Click "Sync Firestore Leads" to pull live inquiries.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ROW 3: CONNECTED CLIENT ORGANIZATIONS DIRECTORY -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px;">
            <div>
                <h2 style="font-size: 16.5px; margin: 0;">Connected Client Organizations</h2>
                <p class="help" style="margin: 2px 0 0;">Inspect tenant status, plan tiers, users, and AI assistants.</p>
            </div>
            <a href="{{ route('admin.super.organizations') }}" class="btn btn-secondary">View All Directory</a>
        </div>

        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Organization</th>
                        <th>Status</th>
                        <th>Plan</th>
                        <th>Users</th>
                        <th>AI Requests</th>
                        <th>Assistant</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($organizations as $org)
                        <tr>
                            <td>
                                <strong>{{ $org->name }}</strong>
                                <div style="font-size: 11px; color: var(--aprilo-muted);">ID: {{ substr($org->id, 0, 8) }}</div>
                            </td>
                            <td>
                                <span class="pill" style="background: {{ $org->status === 'active' ? '#ECF8F2' : ($org->status === 'suspended' ? '#FDEEEE' : '#FEF5E7') }}; color: {{ $org->status === 'active' ? '#087D4A' : ($org->status === 'suspended' ? '#B91C1C' : '#9A5308') }}; text-transform: capitalize;">
                                    {{ $org->status }}
                                </span>
                            </td>
                            <td>
                                <span class="pill" style="background: var(--aprilo-surface-alt); color: var(--aprilo-navy); text-transform: capitalize;">
                                    {{ $org->plan ?? 'Enterprise' }}
                                </span>
                            </td>
                            <td style="font-weight: 600; font-variant-numeric: tabular-nums;">{{ $org->users_count }}</td>
                            <td style="font-weight: 600; font-variant-numeric: tabular-nums;">{{ $org->questions_count }}</td>
                            <td>{{ $org->settings->assistant_name ?? 'Aprilo Bot' }}</td>
                            <td style="text-align: right;">
                                <button type="button" class="btn btn-secondary" style="padding: 5px 11px; font-size: 12px;" onclick="toggleOrgInspector('{{ $org->id }}')">
                                    Quick Edit
                                </button>
                            </td>
                        </tr>
                        <tr id="inspector-{{ $org->id }}" style="display: none; background: var(--aprilo-surface-alt);">
                            <td colspan="7" style="padding: 16px;">
                                <form method="POST" action="{{ route('admin.super.organizations.update', $org) }}">
                                    @csrf
                                    @method('PATCH')
                                    <div style="display: grid; grid-template-columns: 1fr 1fr auto; gap: 14px; align-items: end;">
                                        <label class="field">
                                            Organization Status
                                            <select name="status">
                                                <option value="active" @selected($org->status === 'active')>Active</option>
                                                <option value="suspended" @selected($org->status === 'suspended')>Suspended</option>
                                                <option value="trial" @selected($org->status === 'trial')>Free Trial</option>
                                            </select>
                                        </label>
                                        <label class="field">
                                            Subscribed Plan
                                            <select name="plan">
                                                <option value="starter" @selected($org->plan === 'starter')>Starter Tier</option>
                                                <option value="growth" @selected($org->plan === 'growth')>Growth Tier</option>
                                                <option value="enterprise" @selected($org->plan === 'enterprise')>Enterprise Tier</option>
                                            </select>
                                        </label>
                                        <div style="display: flex; gap: 8px;">
                                            <button class="btn" type="submit">Update</button>
                                            <button class="btn btn-secondary" type="button" onclick="toggleOrgInspector('{{ $org->id }}')">Cancel</button>
                                        </div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="help">No organizations registered yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script>
        // Segmented horizontal tab switching
        document.querySelectorAll('[data-chart-tab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = btn.getAttribute('data-chart-tab');
                document.querySelectorAll('[data-chart-tab]').forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                document.querySelectorAll('.ap-chart-pane').forEach((p) => { p.style.display = 'none'; });
                const pane = document.getElementById('pane-' + target);
                if (pane) pane.style.display = 'block';
            });
        });

        const organizationAnalytics = @json($organizationAnalytics);
        const chartColors = ['#16A765', '#172A35', '#F39A36', '#087D4A', '#64748b'];
        function makeChart(id, config) { const canvas = document.getElementById(id); if (canvas && window.Chart) new Chart(canvas, config); }

        makeChart('organizationChart', {
            type: 'bar',
            data: {
                labels: organizationAnalytics.map((i) => i.name),
                datasets: [
                    { label: 'Chat Requests', data: organizationAnalytics.map((i) => i.questions), backgroundColor: '#172A35', borderRadius: 6 },
                    { label: 'Resolved', data: organizationAnalytics.map((i) => i.resolved), backgroundColor: '#16A765', borderRadius: 6 },
                    { label: 'Users', data: organizationAnalytics.map((i) => i.users), backgroundColor: '#F39A36', borderRadius: 6 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });

        makeChart('revenueChart', {
            type: 'bar',
            data: {
                labels: organizationAnalytics.map((i) => i.name),
                datasets: [{ label: 'Paid Revenue ($)', data: organizationAnalytics.map((i) => i.revenue), backgroundColor: '#16A765', borderRadius: 6 }]
            },
            options: { responsive: true, maintainAspectRatio: false, indexAxis: 'y', scales: { x: { beginAtZero: true } }, plugins: { legend: { display: false } } }
        });

        makeChart('platformChart', {
            type: 'bar',
            data: {
                labels: ['Organizations', 'Users', 'Agents', 'Employees', 'WhatsApp'],
                datasets: [{ label: 'Count', data: [{{ $orgCount }}, {{ $totalUsers }}, {{ $agentCount }}, {{ $employeeCount }}, {{ $whatsappOrganizations }}], backgroundColor: chartColors, borderRadius: 8 }]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }, plugins: { legend: { display: false } } }
        });

        async function loadFirebaseAnalytics() {
            const status = document.getElementById('firebaseStatus');
            try {
                const [{ initializeApp }, firestore] = await Promise.all([
                    import('https://www.gstatic.com/firebasejs/12.16.0/firebase-app.js'),
                    import('https://www.gstatic.com/firebasejs/12.16.0/firebase-firestore.js')
                ]);
                const app = initializeApp({
                    apiKey: 'AIzaSyDU5Ce2X5w35sZH81e5nX9i41xXj6YXoMg',
                    authDomain: 'aprilo-infotech.firebaseapp.com',
                    projectId: 'aprilo-infotech',
                    storageBucket: 'aprilo-infotech.firebasestorage.app',
                    messagingSenderId: '113916326733',
                    appId: '1:113916326733:web:5659980b28225e34b6fd04'
                }, 'super-admin-analytics');
                const db = firestore.getFirestore(app);
                const snapshot = await firestore.getDocs(firestore.collection(db, 'conversations'));
                const conversations = snapshot.docs.map((item) => ({ id: item.id, ...item.data() }));
                const channels = conversations.reduce((res, item) => {
                    const ch = String(item.channel || 'website').toLowerCase();
                    res[ch] = (res[ch] || 0) + 1;
                    return res;
                }, {});
                document.getElementById('firebaseConversations').textContent = conversations.length.toLocaleString();
                document.getElementById('firebaseMessages').textContent = conversations.reduce((t, i) => t + (i.ai_query_count || 1), 0).toLocaleString();
                document.getElementById('firebaseWhatsApp').textContent = conversations.filter(c => c.ai_resolved).length.toLocaleString();
                document.getElementById('firebaseActive').textContent = conversations.filter(c => ['open', 'waiting', 'active'].includes(c.status)).length.toLocaleString();
                status.textContent = 'Live from Firestore (' + conversations.length + ' records)';
                status.style.background = '#ECF8F2';
                status.style.color = '#087D4A';
                makeChart('channelChart', {
                    type: 'doughnut',
                    data: { labels: Object.keys(channels), datasets: [{ data: Object.values(channels), backgroundColor: chartColors, borderWidth: 0 }] },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
                });
            } catch {
                status.textContent = 'Firestore sync ready';
            }
        }
        loadFirebaseAnalytics();

        function toggleOrgInspector(id) {
            const row = document.getElementById('inspector-' + id);
            if (row) row.style.display = row.style.display === 'none' ? 'table-row' : 'none';
        }
    </script>
@endsection
