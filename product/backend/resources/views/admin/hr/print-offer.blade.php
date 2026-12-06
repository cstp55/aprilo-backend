<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Offer Letter {{ $offer->offer_number }} — {{ $offer->application->candidate->name }}</title>
    <style>
        body { font-family: 'Inter', -apple-system, sans-serif; margin: 0; padding: 32px; background: #f1f5f9; color: #0f172a; }
        .bar { max-width: 820px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .themes { display: flex; gap: 8px; }
        .tbtn { padding: 7px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; text-decoration: none; border: 1px solid #cbd5e1; background: #fff; color: #334155; }
        .tbtn.active { background: #0f172a; color: #fff; border-color: #0f172a; }
        .pbtn { background: #065f46; color: #fff; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 18px 45px rgba(15,23,42,0.08); border: 1px solid #e2e8f0; }
        .hero { padding: 36px 48px; }
        .theme-emerald .hero { background: linear-gradient(135deg, #064e3b, #047857); color: #fff; }
        .theme-midnight .hero { background: linear-gradient(135deg, #0f172a, #1e3a8a); color: #fff; }
        .theme-minimal .hero { background: #fff; color: #0f172a; border-bottom: 2px solid #0f172a; }
        .org { font-size: 24px; font-weight: 800; margin: 0; letter-spacing: -0.02em; }
        .sub { font-size: 12px; opacity: .82; margin-top: 4px; }
        .meta-row { display: flex; justify-content: space-between; margin-top: 18px; font-size: 12px; opacity: .9; }
        .content { padding: 40px 48px; font-size: 14px; line-height: 1.75; }
        .comp-table { width: 100%; border-collapse: collapse; margin: 22px 0; border: 1px solid #e2e8f0; }
        .comp-table th, .comp-table td { padding: 11px 14px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 13px; }
        .comp-table th { background: #f8fafc; font-weight: 700; color: #475569; }
        .sig-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 48px; padding-top: 20px; border-top: 1px solid #e2e8f0; }
        .sig-line { margin-top: 34px; border-top: 1px solid #94a3b8; padding-top: 6px; font-size: 12px; color: #475569; }
        @media print { body { background: #fff; padding: 0; } .bar { display: none; } .sheet { box-shadow: none; border: none; border-radius: 0; } }
    </style>
</head>
<body class="theme-{{ $theme }}">
    <div class="bar">
        <div class="themes">
            <a class="tbtn {{ $theme === 'emerald' ? 'active' : '' }}" href="?theme=emerald">Executive Emerald</a>
            <a class="tbtn {{ $theme === 'midnight' ? 'active' : '' }}" href="?theme=midnight">Modern Midnight</a>
            <a class="tbtn {{ $theme === 'minimal' ? 'active' : '' }}" href="?theme=minimal">Clean Minimal</a>
        </div>
        <button class="pbtn" onclick="window.print()">Print / Save PDF</button>
    </div>

    <div class="sheet">
        <div class="hero">
            <h1 class="org">{{ $offer->organization->name }}</h1>
            <div class="sub">Official Offer of Employment · Powered by Aprilo HR</div>
            <div class="meta-row">
                <span><strong>Offer Ref:</strong> {{ $offer->offer_number }}</span>
                <span><strong>Date:</strong> {{ now()->format('F d, Y') }}</span>
                <span><strong>Status:</strong> {{ strtoupper($offer->status) }}</span>
            </div>
        </div>

        <div class="content">
            <p>Dear <strong>{{ $offer->application->candidate->name }}</strong>,</p>
            <p>
                Following our interviews and evaluation, we are delighted to offer you the position of
                <strong>{{ $offer->designation }}</strong> at <strong>{{ $offer->organization->name }}</strong>
                with an expected joining date of <strong>{{ $offer->joining_date?->format('F d, Y') }}</strong>.
            </p>

            <table class="comp-table">
                <thead>
                    <tr>
                        <th>Compensation Component</th>
                        <th>Annual Amount ({{ $offer->currency }})</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Fixed Base Salary</td>
                        <td>{{ number_format((int) ($offer->compensation_json['base_salary'] ?? 0)) }} {{ $offer->currency }}</td>
                    </tr>
                    <tr>
                        <td>Performance &amp; Variable Bonus</td>
                        <td>{{ number_format((int) ($offer->compensation_json['variable_bonus'] ?? 0)) }} {{ $offer->currency }}</td>
                    </tr>
                    <tr style="background: #f8fafc; font-weight: 800;">
                        <td>Total Annual Cost to Company (CTC)</td>
                        <td>{{ number_format((int) ($offer->compensation_json['total_ctc'] ?? 0)) }} {{ $offer->currency }}</td>
                    </tr>
                </tbody>
            </table>

            <p>
                This offer is subject to successful completion of our eKYC verification (PAN &amp; Aadhaar) and reference verification.
                @if ($offer->expires_at)
                    Please confirm your acceptance on or before <strong>{{ $offer->expires_at->format('F d, Y') }}</strong>.
                @endif
            </p>

            <div class="sig-grid">
                <div>
                    <strong>For {{ $offer->organization->name }}</strong>
                    <div class="sig-line">
                        Authorized Signatory ({{ $offer->approver?->name ?? 'HR Operations' }})
                    </div>
                </div>
                <div>
                    <strong>Candidate Acceptance</strong>
                    <div class="sig-line">
                        {{ $offer->application->candidate->name }} · Signature &amp; Date
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
