@extends('admin.layout')

@section('title', 'Aprilo Sales — Revenue Automation Overview')

@section('content')
    <div class="header">
        <div>
            <div class="eyebrow" style="color: #0F52BA;">Aprilo Sales</div>
            <h1>Revenue &amp; Lead Automation Console</h1>
            <p class="help">
                Monitor Hybrid AI lead qualification, WhatsApp Cloud API channels, drip sequences, automation rules, and Shopify/Magento 2 commerce sync across {{ $isSuper ? 'all organizations' : 'your workspace' }}.
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            @if ($isSuper && Route::has('admin.super.products'))
                <a href="{{ route('admin.super.products') }}" class="button" style="width: auto; padding: 10px 16px; background: #0F52BA;">Manage Product &amp; Plans</a>
            @endif
            @if ($isSuper && Route::has('admin.super.whatsapp-campaigns'))
                <a href="{{ route('admin.super.whatsapp-campaigns') }}" class="button" style="width: auto; padding: 10px 16px; background: transparent; border: 1px solid #0F52BA; color: #0F52BA;">WhatsApp Campaigns</a>
            @endif
        </div>
    </div>

    <div class="grid grid-4" style="margin-bottom: 24px;">
        <div class="card" style="border-left: 4px solid #0F52BA;">
            <div class="metric">{{ $leadsCount }}</div>
            <div class="label">Captured Leads</div>
            <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">{{ $conversationsCount }} active conversations</div>
        </div>
        <div class="card" style="border-left: 4px solid #C2410C;">
            <div class="metric">{{ $hotDealsCount }} / {{ $dealsCount }}</div>
            <div class="label">Hot Qualified Deals</div>
            <div style="font-size: 11px; color: #C2410C; margin-top: 4px; font-weight: 700;">₹{{ number_format($pipelineValue) }} pipeline value</div>
        </div>
        <div class="card" style="border-left: 4px solid #0D7A5F;">
            <div class="metric">{{ $whatsappChannelsCount }}</div>
            <div class="label">WhatsApp Cloud Channels</div>
            <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">{{ $campaignsCount }} broadcast campaigns</div>
        </div>
        <div class="card" style="border-left: 4px solid #7C3AED;">
            <div class="metric">{{ $automationRulesCount }}</div>
            <div class="label">Active Automation Rules</div>
            <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">{{ $dripSequencesCount }} drips · {{ $commerceStoresCount }} stores</div>
        </div>
    </div>

    @if ($salesProduct)
        <div class="card" style="margin-bottom: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <div>
                    <h2 style="font-size: 16px; font-weight: 700; margin: 0;">Aprilo Sales Catalog Plans</h2>
                    <p style="font-size: 12px; color: var(--muted); margin: 4px 0 0 0;">Slug: <code>{{ $salesProduct->slug }}</code> · Status: <strong>{{ ucfirst($salesProduct->status) }}</strong></p>
                </div>
            </div>
            <div class="grid grid-3">
                @foreach ($salesProduct->plans as $plan)
                    <div style="padding: 14px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <strong>{{ $plan->name }}</strong>
                            @if ($plan->is_popular)
                                <span class="pill" style="background: #EFF5FF; color: #0F52BA; font-size: 11px;">Popular</span>
                            @endif
                        </div>
                        <div style="font-size: 20px; font-weight: 700; margin-top: 6px;">₹{{ number_format((float) $plan->price) }}<span style="font-size: 12px; font-weight: 400; color: var(--muted);">/{{ $plan->billing_cycle }}</span></div>
                        <div style="font-size: 11px; color: var(--muted); margin-top: 4px;">Limit: {{ number_format((int) $plan->request_limit) }} msgs/mo</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card">
        <h2 style="font-size: 16px; font-weight: 700; margin: 0 0 14px 0;">Recent Qualified Deals</h2>
        @if ($recentDeals->isEmpty())
            <p class="help">No sales deals captured yet. Connect a WhatsApp Cloud API channel, Meta Lead Ad, or Shopify/Magento store via <code>/api/v1/sales/*</code>.</p>
        @else
            <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                <thead>
                    <tr style="text-align: left; border-bottom: 1px solid #e2e8f0; color: var(--muted);">
                        <th style="padding: 8px 6px;">Deal</th>
                        @if ($isSuper)
                            <th style="padding: 8px 6px;">Organization</th>
                        @endif
                        <th style="padding: 8px 6px;">Stage</th>
                        <th style="padding: 8px 6px;">Score</th>
                        <th style="padding: 8px 6px;">Est. Value</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentDeals as $deal)
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 10px 6px;">
                                <strong>{{ $deal->title }}</strong>
                                <div style="font-size: 11px; color: var(--muted);">{{ $deal->lead?->phone ?: $deal->lead?->email }}</div>
                            </td>
                            @if ($isSuper)
                                <td style="padding: 10px 6px;">{{ $deal->organization?->name ?? '—' }}</td>
                            @endif
                            <td style="padding: 10px 6px;">{{ $deal->stage?->name ?? 'New' }}</td>
                            <td style="padding: 10px 6px;">
                                <span class="pill" style="font-size: 11px; background: {{ $deal->score_tier === 'hot' ? '#FFF4ED' : '#EFF5FF' }}; color: {{ $deal->score_tier === 'hot' ? '#C2410C' : '#0F52BA' }};">
                                    {{ $deal->lead_score }} ({{ ucfirst($deal->score_tier) }})
                                </span>
                            </td>
                            <td style="padding: 10px 6px;">₹{{ number_format($deal->estimated_value) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
