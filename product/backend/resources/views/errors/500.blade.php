<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Oops! Something went wrong' }} — Aprilo</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@600;700&display=swap" rel="stylesheet">
    <style>
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            background: #F5F7F5; color: #172B26; font-family: 'Inter', -apple-system, sans-serif; padding: 24px;
        }
        .err-card {
            width: 100%; max-width: 480px; background: #fff; border: 1px solid #E5EBE6; border-radius: 18px;
            padding: 32px 28px; text-align: center; box-shadow: 0 14px 36px rgba(23, 42, 53, 0.08);
        }
        .err-logo {
            width: 48px; height: 48px; border-radius: 12px; background: #F0F5F1; border: 1px solid #E5EBE6;
            display: inline-flex; align-items: center; justify-content: center; margin-bottom: 16px; padding: 6px;
        }
        .err-logo img { width: 100%; height: 100%; object-fit: contain; }
        .err-badge {
            display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px;
            background: #FEF5E7; color: #9A5308; font-size: 11.5px; font-weight: 700; margin-bottom: 10px;
        }
        h1 { font-family: 'Outfit', sans-serif; font-size: 24px; font-weight: 700; color: #172A35; margin: 0 0 8px; }
        p { font-size: 13.5px; color: #75847D; line-height: 1.55; margin: 0 0 22px; }
        .err-actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
        .btn {
            display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 999px;
            font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid #16A765;
            background: #16A765; color: #fff;
        }
        .btn:hover { background: #087D4A; border-color: #087D4A; }
        .btn-sec { background: #fff; color: #172A35; border-color: #E5EBE6; }
        .btn-sec:hover { background: #F0F5F1; }
        .err-ref { margin-top: 18px; font-size: 11px; color: #94a3b8; font-family: monospace; }
    </style>
</head>
<body>
    <div class="err-card">
        <div class="err-logo"><img src="{{ asset('logo.png') }}" alt="Aprilo"></div>
        <div><span class="err-badge">{{ $code ?? '500' }} · Technical Notice</span></div>
        <h1>{{ $heading ?? 'Oops! Something went wrong' }}</h1>
        <p>{{ $message ?? 'We ran into a temporary technical error while processing your request. Our team has been notified. Please try again in a moment.' }}</p>
        <div class="err-actions">
            <button type="button" class="btn" onclick="window.location.reload()">Try Again</button>
            <a href="{{ url('/admin') }}" class="btn btn-sec">Back to Dashboard</a>
        </div>
        <div class="err-ref">Ref: APR-{{ strtoupper(substr(md5((string) now()->timestamp), 0, 8)) }}</div>
    </div>
</body>
</html>
