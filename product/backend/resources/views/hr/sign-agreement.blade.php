<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $agreement->agreement_title }} — {{ $brand?->company_display_name ?: $agreement->organization->name }}</title>
    <style>
        body { margin: 0; font-family: 'Inter', system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; padding: 28px 16px; }
        .doc-shell { max-width: 780px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06); }
        .doc-head { padding: 22px 28px; border-bottom: 1px solid #e2e8f0; border-top: 6px solid {{ $brand?->primary_color ?: '#059669' }}; display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        .doc-head h1 { margin: 0; font-size: 19px; color: {{ $brand?->secondary_color ?: '#0f172a' }}; }
        .doc-sub { font-size: 12.5px; color: #64748b; margin-top: 3px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 11.5px; font-weight: 700; text-transform: uppercase; }
        .badge.signed { background: #d1fae5; color: #065f46; }
        .badge.pending { background: #fef3c7; color: #92400e; }
        .doc-body { padding: 24px 28px; white-space: pre-wrap; font-size: 14px; line-height: 1.7; color: #1e293b; border-bottom: 1px solid #f1f5f9; }
        .sign-section { padding: 24px 28px; background: #f8fafc; }
        .cert-box { background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px; padding: 18px; color: #065f46; }
        .cert-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin-top: 12px; font-size: 12.5px; }
        .hash-box { margin-top: 10px; font-family: monospace; font-size: 11px; background: #ffffff; padding: 8px 10px; border-radius: 6px; border: 1px solid #a7f3d0; word-break: break-all; }
        .form-stack { display: flex; flex-direction: column; gap: 14px; }
        label { font-size: 13px; font-weight: 600; color: #334155; display: block; margin-bottom: 5px; }
        input[type="text"] { width: 100%; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; font-size: 15px; font-family: Georgia, serif; }
        .check-row { display: flex; align-items: flex-start; gap: 8px; font-size: 13px; color: #334155; }
        .btn { background: {{ $brand?->primary_color ?: '#059669' }}; color: #ffffff; border: 0; border-radius: 8px; padding: 11px 18px; font-size: 14px; font-weight: 600; cursor: pointer; align-self: flex-start; }
        .btn-outline { background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; margin-top: 12px; }
        .err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 10px 12px; border-radius: 8px; font-size: 13px; }
        @media print { .no-print { display: none; } body { background: #fff; padding: 0; } .doc-shell { box-shadow: none; border: 0; } }
    </style>
</head>
<body>
    <div class="doc-shell">
        <div class="doc-head">
            <div>
                <h1>{{ $brand?->company_display_name ?: $agreement->organization->name }}</h1>
                <div class="doc-sub">{{ $agreement->agreement_title }} · Employee: {{ $agreement->employee->name }}</div>
            </div>
            <span class="badge {{ $agreement->status === 'signed' ? 'signed' : 'pending' }}">
                {{ $agreement->status === 'signed' ? 'Digitally Signed' : 'Awaiting Signature' }}
            </span>
        </div>

        <div class="doc-body">{{ $agreement->agreement_body }}</div>

        <div class="sign-section">
            @if ($agreement->status === 'signed')
                <div class="cert-box">
                    <strong>Digitally Signed &amp; Archived Certificate</strong>
                    <div class="cert-grid">
                        <div><strong>Signed By:</strong> {{ $agreement->signed_by_name }}</div>
                        <div><strong>Email:</strong> {{ $agreement->signed_email }}</div>
                        <div><strong>Signed At:</strong> {{ $agreement->signed_at?->format('d M Y, h:i A T') }}</div>
                        <div><strong>IP Address:</strong> {{ $agreement->signed_ip }}</div>
                    </div>
                    <div class="hash-box">SHA-256 Document Hash: {{ $agreement->document_hash }}</div>
                    <button type="button" class="btn-outline no-print" onclick="window.print()">Print / Save Signed PDF</button>
                </div>
            @else
                @if ($errors->any())
                    <div class="err">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('hr.public.sign-agreement.submit', ['token' => $agreement->sign_token]) }}" class="form-stack">
                    @csrf
                    <div>
                        <label for="signed_by_name">Type Your Full Legal Name as Your Digital Signature</label>
                        <input id="signed_by_name" name="signed_by_name" type="text" required minlength="3" value="{{ old('signed_by_name', $agreement->employee->name) }}" placeholder="Full legal name">
                    </div>
                    <label class="check-row">
                        <input type="checkbox" name="consent_accepted" value="1" required>
                        <span>I have read and agree to the {{ $agreement->agreement_title }} above and consent to digitally signing this document.</span>
                    </label>
                    <button type="submit" class="btn">Digitally Sign &amp; Archive Agreement</button>
                </form>
            @endif
        </div>
    </div>
</body>
</html>
