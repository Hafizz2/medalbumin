{{--
    Shared design for every error page (404, 403, 402, 419, 429, 500, 503 …).
    Self-contained on purpose: inline styles, no Vite build, no database or session,
    so it still shows when the error is the database or a missing build.
    Pages set: $code, $title, $message, and optionally $icon (path), $retry, $pricing, $login, $refresh.
--}}
@php
    try {
        $path = trim((string) request()->path(), '/');
    } catch (\Throwable) {
        $path = '';
    }
    $inAdmin = str_starts_with($path, 'admin');
    $inApp = str_starts_with($path, 'app');
    $homeUrl = url($inAdmin ? '/admin' : ($inApp ? '/app' : '/'));
    $homeLabel = $inAdmin ? 'Admin home' : ($inApp ? 'Back to the web app' : 'Go to the homepage');
    $loginUrl = url($inAdmin ? '/admin/login' : '/app/login');
    $support = config('services.support.email') ?: 'contact@medalbumin.com';
    // A short reason given by the app (e.g. abort(403, '…')), shown for permission errors only.
    $detail = null;
    if (isset($exception) && in_array((int) $code, [402, 403], true)) {
        $m = trim((string) $exception->getMessage());
        if ($m !== '' && $m !== 'This action is unauthorized.' && mb_strlen($m) <= 200) {
            $detail = $m;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#062A5E">
    @if (! empty($refresh))<meta http-equiv="refresh" content="{{ (int) $refresh }}">@endif
    <title>{{ $title }} · MedAlbumin</title>
    <link rel="icon" href="{{ asset('images/app-icon-192.png') }}">
    <style>
        *{box-sizing:border-box;margin:0}
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
            font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Ethiopic",sans-serif;
            background:#F4F7FB;color:#0B1F3A;-webkit-font-smoothing:antialiased}
        .card{width:100%;max-width:460px;background:#fff;border:1px solid #E3E9F2;border-radius:28px;
            padding:36px 28px 28px;text-align:center;box-shadow:0 18px 50px -24px rgba(6,42,94,.25);position:relative;overflow:hidden}
        .pulse{position:absolute;left:0;right:0;top:0;height:120px;opacity:.9}
        .brand{display:inline-flex;align-items:center;gap:10px;text-decoration:none;position:relative}
        .tile{width:40px;height:40px;border-radius:12px;background:#fff;border:1px solid #E3E9F2;display:flex;align-items:center;justify-content:center}
        .tile img{width:28px;height:32px;object-fit:contain}
        .word{font-weight:800;font-size:20px;letter-spacing:-.01em}.word b{color:#062A5E}.word i{font-style:normal;color:#017F8E}
        .icon{width:84px;height:84px;margin:26px auto 10px;border-radius:26px;display:flex;align-items:center;justify-content:center;background:#EDF7F9;position:relative}
        .code{font-size:13px;font-weight:700;letter-spacing:.14em;color:#017F8E;text-transform:uppercase;margin-top:6px}
        h1{font-size:26px;line-height:1.2;letter-spacing:-.02em;color:#062A5E;margin-top:8px}
        p{color:#4A5B73;font-size:15px;line-height:1.55;margin-top:10px}
        .detail{margin-top:14px;padding:10px 14px;border-radius:14px;background:#FFF7E6;color:#7A5A12;font-size:14px}
        .actions{display:flex;flex-direction:column;gap:10px;margin-top:24px}
        .btn{display:flex;align-items:center;justify-content:center;height:48px;border-radius:14px;font-weight:600;font-size:15px;text-decoration:none;cursor:pointer;border:0;font-family:inherit}
        .primary{background:#062A5E;color:#fff}.primary:hover{background:#12407F}
        .light{background:#EDF2F8;color:#062A5E}.light:hover{background:#E1E9F3}
        .foot{margin-top:22px;font-size:13px;color:#7A8AA0}.foot a{color:#017F8E;text-decoration:none;font-weight:600}
    </style>
</head>
<body>
<main class="card" role="main">
    <svg class="pulse" aria-hidden="true" viewBox="0 0 460 120" preserveAspectRatio="none">
        <path d="M0 70 H180 l12 -18 l14 40 l16 -60 l16 52 l12 -14 H460" fill="none" stroke="#DDF3F5" stroke-width="3" stroke-linejoin="round"/>
    </svg>
    <a class="brand" href="{{ $homeUrl }}" aria-label="MedAlbumin">
        <span class="tile"><img src="{{ asset('images/medalbumin-mark.png') }}" alt=""></span>
        <span class="word"><b>Med</b><i>Albumin</i></span>
    </a>

    <div class="icon" aria-hidden="true">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#017F8E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $icon ?? '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/>' !!}</svg>
    </div>
    <div class="code">Error {{ $code }}</div>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    @if ($detail)<div class="detail">{{ $detail }}</div>@endif

    <div class="actions">
        @if (! empty($retry))
            <button type="button" class="btn primary" onclick="location.reload()">Try again</button>
            <a class="btn light" href="{{ $homeUrl }}">{{ $homeLabel }}</a>
        @else
            <a class="btn primary" href="{{ $homeUrl }}">{{ $homeLabel }}</a>
        @endif
        @if (! empty($login))<a class="btn light" href="{{ $loginUrl }}">Log in</a>@endif
        @if (! empty($pricing) && ! $inAdmin)<a class="btn light" href="{{ url('/pricing') }}">See full access</a>@endif
        @if (empty($retry))<button type="button" class="btn light" onclick="history.length > 1 ? history.back() : location.assign('{{ $homeUrl }}')">Go back</button>@endif
    </div>

    <div class="foot">Need help? <a href="mailto:{{ $support }}">{{ $support }}</a></div>
</main>
</body>
</html>
