@extends('admin.layout')

@section('title', 'Firestore Product Analytics')

@section('content')
    <div class="header">
        <div>
            <div class="eyebrow" style="color: #0F52BA;">Firestore Live Telemetry</div>
            <h1>Product Visit &amp; Country Analytics</h1>
            <p class="help">
                Live data pulled from Cloud Firestore collection <code>{{ $analytics['collection'] }}</code>
                (project <code>{{ $analytics['project_id'] }}</code> · auth: <strong>{{ $analytics['auth_mode'] === 'service_account' ? 'Service Account' : 'API Key' }}</strong>).
            </p>
        </div>
        <div style="display: flex; gap: 8px; align-items: center;">
            <form method="POST" action="{{ route('admin.super.analytics.refresh') }}">
                @csrf
                <button type="submit" class="button" style="width: auto; padding: 10px 16px; background: #0F52BA;">
                    Refresh from Firestore
                </button>
            </form>
        </div>
    </div>

    @if (session('status'))
        <div class="card" style="margin-bottom: 18px; border-left: 4px solid #0D7A5F; background: #F0FDF9;">
            <strong>{{ session('status') }}</strong>
        </div>
    @endif

    @if ($analytics['permission_denied'])
        <div class="card" style="margin-bottom: 24px; border-left: 4px solid #C2410C; background: #FFF7ED;">
            <h3 style="margin: 0 0 6px 0; color: #C2410C; font-size: 15px;">Firestore Service Account Required to Read <code>product_analytics</code></h3>
            <p style="margin: 0; font-size: 13px; color: #7C2D12; line-height: 1.5;">
                Your <code>firestore.rules</code> intentionally set <code>allow read: if false</code> on <code>product_analytics</code> so public visitors cannot read visit counts.
                To display Firestore analytics here securely:
            </p>
            <ol style="margin: 8px 0 0 18px; font-size: 13px; color: #7C2D12; line-height: 1.6;">
                <li>In Firebase Console → Project Settings → Service Accounts, generate a new private key JSON.</li>
                <li>Save it to <code>storage/app/firebase-service-account.json</code> (or set <code>FIREBASE_CREDENTIALS=/path/to/key.json</code> in <code>.env</code>).</li>
                <li>Click <strong>Refresh from Firestore</strong> above.</li>
            </ol>
        </div>
    @endif

    <!-- KPI Row -->
    <div class="grid grid-4" style="margin-bottom: 24px;">
        <div class="card" style="border-left: 4px solid #0F52BA;">
            <div class="metric">{{ number_format($analytics['totals']['total_visits']) }}</div>
            <div class="label">Total Product Visits</div>
            <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">Across all tracked product pages</div>
        </div>
        <div class="card" style="border-left: 4px solid #0D7A5F;">
            <div class="metric">{{ $analytics['totals']['tracked_products'] }}</div>
            <div class="label">Tracked Products</div>
            <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">Top: {{ $analytics['totals']['top_product'] }}</div>
        </div>
        <div class="card" style="border-left: 4px solid #C2410C;">
            <div class="metric">{{ $analytics['totals']['unique_countries'] }}</div>
            <div class="label">Active Countries</div>
            <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">Top: {{ $analytics['totals']['top_country'] }}</div>
        </div>
        <div class="card" style="border-left: 4px solid #7C3AED;">
            <div class="metric">{{ count($analytics['categories']) }}</div>
            <div class="label">Product Categories</div>
            <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">Last synced {{ \Illuminate\Support\Carbon::parse($analytics['synced_at'])->diffForHumans() }}</div>
        </div>
    </div>

    <!-- Product Breakdown & Global Countries -->
    <div class="grid grid-3" style="gap: 20px; align-items: start;">
        <div class="card" style="grid-column: span 2;">
            <h2 style="font-size: 16px; font-weight: 700; margin: 0 0 14px 0;">Product Page Visits (Firestore)</h2>
            @if (empty($analytics['products']))
                <p class="help">No product visit records found yet in Firestore <code>product_analytics</code>.</p>
            @else
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <thead>
                        <tr style="text-align: left; border-bottom: 1px solid #e2e8f0; color: var(--muted);">
                            <th style="padding: 8px 6px;">Product</th>
                            <th style="padding: 8px 6px;">Category</th>
                            <th style="padding: 8px 6px;">Visits</th>
                            <th style="padding: 8px 6px;">Top Countries</th>
                            <th style="padding: 8px 6px;">Last Path</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($analytics['products'] as $product)
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 10px 6px;">
                                    <strong>{{ $product['name'] }}</strong>
                                    <div style="font-size: 11px; color: var(--muted);"><code>{{ $product['slug'] }}</code></div>
                                </td>
                                <td style="padding: 10px 6px;">{{ $product['category'] }}</td>
                                <td style="padding: 10px 6px;">
                                    <strong style="color: #0F52BA; font-size: 14px;">{{ number_format($product['total_visits']) }}</strong>
                                </td>
                                <td style="padding: 10px 6px;">
                                    @if (! empty($product['countries']))
                                        <div style="display: flex; flex-wrap: wrap; gap: 4px;">
                                            @foreach (array_slice($product['countries'], 0, 4) as $c)
                                                <span class="pill" style="font-size: 11px; background: #EFF5FF; color: #0F52BA;">
                                                    {{ $c['country_code'] }}: {{ $c['visits'] }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span style="color: var(--muted);">{{ $product['last_country'] }}</span>
                                    @endif
                                </td>
                                <td style="padding: 10px 6px; font-size: 12px; color: var(--muted);">
                                    <code>{{ $product['last_path'] }}</code>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div style="display: flex; flex-direction: column; gap: 20px;">
            <div class="card">
                <h2 style="font-size: 16px; font-weight: 700; margin: 0 0 14px 0;">Traffic by Country</h2>
                @if (empty($analytics['countries']))
                    <p class="help">No country subcollection data available yet.</p>
                @else
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        @foreach (array_slice($analytics['countries'], 0, 10) as $country)
                            <div>
                                <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                                    <strong>{{ $country['country_name'] }} ({{ $country['country_code'] }})</strong>
                                    <span>{{ number_format($country['visits']) }} ({{ $country['share_pct'] }}%)</span>
                                </div>
                                <div style="height: 8px; background: #f1f5f9; border-radius: 999px; overflow: hidden;">
                                    <div style="height: 100%; background: #0F52BA; width: {{ max(4, $country['share_pct']) }}%;"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card">
                <h2 style="font-size: 16px; font-weight: 700; margin: 0 0 14px 0;">Traffic by Category</h2>
                @if (empty($analytics['categories']))
                    <p class="help">No category totals yet.</p>
                @else
                    <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                        @foreach ($analytics['categories'] as $cat)
                            <div style="display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px solid #f1f5f9;">
                                <span>{{ $cat['name'] }}</span>
                                <strong>{{ number_format($cat['visits']) }} ({{ $cat['share_pct'] }}%)</strong>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
