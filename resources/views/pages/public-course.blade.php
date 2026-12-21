@php
    $types = ['free_class' => 'Kelas Gratis', 'android' => 'Android', 'iphone' => 'iPhone', 'hardware_solution' => 'Hardware Solution'];
    $stores = array_filter(['Unduh di Play Store' => config('services.vbat_app.play_store_url'), 'Unduh di App Store' => config('services.vbat_app.app_store_url')]);
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $course->title }} — VBAT Ponsel</title>
</head>
<body style="margin:0;background:#F5F7FA;font-family:system-ui,-apple-system,sans-serif;padding:24px;">
    <main style="max-width:480px;margin:32px auto;background:#fff;border:1px solid #E2E8F0;border-radius:16px;padding:24px;">
        <span style="display:inline-block;background:#DBEAFE;color:#1E40AF;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;">{{ $types[$course->type] ?? $course->type }}</span>
        <h1 style="margin:14px 0 6px;font-size:20px;color:#0F172A;">{{ $course->title }}</h1>
        <p style="margin:0 0 18px;color:#475569;font-size:14px;line-height:1.5;white-space:pre-line;">{{ $course->description }}</p>
        @if($modules->isNotEmpty())
            <h2 style="margin:0 0 8px;padding-top:16px;border-top:1px solid #E2E8F0;font-size:15px;color:#0F172A;">Modul</h2>
            <ol style="margin:0;padding-left:20px;color:#0F172A;font-size:14px;line-height:1.8;">
                @foreach($modules as $module)<li>{{ $module }}</li>@endforeach
            </ol>
        @endif
        @foreach($stores as $label => $url)
            <a href="{{ $url }}" rel="noopener" style="display:block;margin-top:12px;background:#1a68f0;color:#fff;text-align:center;padding:12px;border-radius:12px;font-size:14px;font-weight:600;text-decoration:none;">{{ $label }}</a>
        @endforeach
        <p style="margin:20px 0 0;color:#475569;font-size:12px;text-align:center;">VBAT Ponsel</p>
    </main>
</body>
</html>
