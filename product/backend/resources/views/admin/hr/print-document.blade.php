<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document->title }} — {{ $document->reference_number }}</title>
    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            color: #111827;
            background: #f3f4f6;
            margin: 0;
            padding: 32px;
        }
        .sheet {
            max-width: 780px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 48px 54px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.06);
        }
        .letterhead {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #065F46;
            padding-bottom: 18px;
            margin-bottom: 28px;
        }
        .org-name {
            font-size: 22px;
            font-weight: 800;
            color: #065F46;
            margin: 0;
        }
        .ref-meta {
            text-align: right;
            font-size: 12px;
            color: #4b5563;
            line-height: 1.6;
        }
        .subject {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 22px;
            color: #111827;
        }
        .body {
            font-size: 14px;
            line-height: 1.75;
            color: #1f2937;
        }
        .footer {
            margin-top: 40px;
            padding-top: 16px;
            border-top: 1px solid #e5e7eb;
            font-size: 11px;
            color: #6b7280;
            display: flex;
            justify-content: space-between;
        }
        .actions {
            max-width: 780px;
            margin: 0 auto 16px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        .btn {
            background: #065F46;
            color: #fff;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .actions { display: none; }
            .sheet { border: none; box-shadow: none; padding: 16px; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button class="btn" onclick="window.print()">Print / Save as PDF</button>
    </div>
    <div class="sheet">
        <div class="letterhead">
            <div>
                <h1 class="org-name">{{ $document->organization->name }}</h1>
                <div style="font-size: 12px; color: #6b7280; margin-top: 4px;">Human Resources &amp; People Operations</div>
            </div>
            <div class="ref-meta">
                <div><strong>Ref:</strong> {{ $document->reference_number }}</div>
                <div><strong>Issued:</strong> {{ $document->issued_at->format('M d, Y') }}</div>
            </div>
        </div>
        <div class="subject">{{ $document->title }}</div>
        <div class="body">{!! $document->rendered_html !!}</div>
        <div class="footer">
            <span>Generated via Aprilo HR Operations</span>
            <span>Issued by {{ $document->issuer?->name ?? 'HR Admin' }}</span>
        </div>
    </div>
</body>
</html>
