<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#062A5E">
    <title>@yield('title', 'Payment') · MedAlbumin</title>
    {{-- Kept tiny on purpose: no web fonts, no framework, works on slow connections. --}}
    <style>
        *,*::before,*::after{box-sizing:border-box}
        body{margin:0;background:#F3F6FA;color:#062A5E;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Ethiopic","Nyala",sans-serif;-webkit-text-size-adjust:100%}
        a{color:#017F8E}
        .wrap{max-width:560px;margin:0 auto;padding:16px 16px 48px}
        .top{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:4px 0 16px}
        .brand{display:inline-flex;align-items:center;gap:9px;font-weight:700;font-size:20px;letter-spacing:-.01em;text-decoration:none;color:#062A5E}.brand b{color:#017F8E;font-weight:700}
        .brand .mark{width:38px;height:38px;border-radius:11px;background:#fff;border:1px solid #E3E8F0;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 2px rgba(6,42,94,.06)}.brand .mark img{object-fit:contain}
        .card{background:#fff;border:1px solid #E3E8F0;border-radius:18px;padding:18px;margin:0 0 12px}
        h1{font-size:24px;line-height:1.2;margin:0 0 6px}
        h2{font-size:17px;margin:0 0 10px}
        .muted{color:#64748B;font-size:13px}
        .row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 0;border-top:1px solid #EBEFF5}
        .row:first-of-type{border-top:0}
        .k{color:#64748B;font-size:13px}.v{font-weight:600;word-break:break-all;text-align:right}
        .mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.02em}
        .big{font-size:22px;font-weight:700}
        .copy{flex:none;border:1px solid #D5DDE8;background:#fff;color:#062A5E;border-radius:10px;padding:6px 10px;font-family:inherit;font-size:13px;font-weight:600;line-height:1;cursor:pointer;min-height:34px}
        .copy.done{background:#E3F4F6;border-color:#017F8E;color:#017F8E}
        .opt{display:block;border:1.5px solid #E3E8F0;border-radius:14px;padding:12px 14px;margin:0 0 8px;cursor:pointer}
        .opt:has(input:checked){border-color:#017F8E;background:#F2FAFB}
        .opt input{margin-right:8px;accent-color:#017F8E}
        .opt .details{display:none;margin-top:8px}
        .opt:has(input:checked) .details{display:block}
        .plans{display:flex;gap:8px;margin:0 0 12px;overflow-x:auto;padding-bottom:2px}
        .plan{flex:1 0 120px;display:flex;flex-direction:column;gap:2px;border:1.5px solid #E3E8F0;border-radius:16px;padding:12px;text-decoration:none;color:#062A5E;background:#fff}
        .plan.on{border-color:#017F8E;background:#F2FAFB;box-shadow:0 0 0 3px rgba(1,127,142,.12)}
        .plan .pname{font-size:13px;font-weight:600}.plan .pprice{font-size:17px;font-weight:700}
        .pay{display:grid;grid-template-columns:28px minmax(0,1fr);column-gap:12px;row-gap:22px}
        .step{width:28px;height:28px;border-radius:999px;background:#062A5E;color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center}
        .grow h2{margin:3px 0 10px}
        .amount,.acct{display:flex;align-items:center;justify-content:space-between;gap:10px}
        .code{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin-top:12px;padding-top:12px;border-top:1px solid #EBEFF5}.code .k{flex-basis:100%}
        .chip{background:#EEF2F7;border-radius:10px;padding:6px 10px;font-weight:700;font-size:16px}
        .opt .oname{font-weight:600}
        .or{display:flex;align-items:center;gap:10px;color:#94A3B8;font-size:12px;margin:14px 0}.or::before,.or::after{content:"";flex:1;height:1px;background:#E3E8F0}
        .drop{position:relative;display:block;border:1.5px dashed #C3CCDA;border-radius:16px;background:#F8FAFC;cursor:pointer;transition:border-color .15s,background .15s}
        .drop:hover,.drop.over{border-color:#017F8E;background:#F2FAFB}
        .drop:focus-within{outline:2px solid #017F8E;outline-offset:2px}
        .drop input{position:absolute;inset:0;width:1px;height:1px;opacity:0;pointer-events:none}
        .drop .empty{display:flex;flex-direction:column;align-items:center;text-align:center;gap:4px;padding:22px 16px;color:#017F8E}.drop .empty strong{color:#062A5E}
        .drop .filled{display:flex;align-items:center;gap:12px;padding:10px;border-style:solid}
        .drop img{width:64px;height:64px;flex:none;object-fit:cover;border-radius:12px;background:#EEF2F7}
        .meta{flex:1;min-width:0;display:flex;flex-direction:column}.meta strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .center{text-align:center}
        [hidden]{display:none!important}
        label.f{display:block;font-weight:600;font-size:14px;margin:12px 0 6px}
        input[type=text],input[type=email]{width:100%;height:46px;border:1px solid #D5DDE8;border-radius:12px;padding:0 12px;font:inherit;font-size:16px;color:#062A5E;background:#fff}
        input[type=file]{width:100%;font-size:14px}
        .btn{display:block;width:100%;border:0;border-radius:14px;background:#062A5E;color:#fff;font-family:inherit;font-size:16px;font-weight:600;line-height:1;padding:15px;margin-top:16px;cursor:pointer;text-align:center;text-decoration:none}
        .btn.light{background:#fff;color:#062A5E;border:1px solid #D5DDE8}
        .note{border-radius:14px;padding:12px 14px;margin:0 0 12px;font-size:14px}
        .ok{background:#E3F4F6;color:#015F6B}.warn{background:#FFF3E8;color:#8A3412}.info{background:#E4ECFB;color:#24418A}.err{background:#FDECEC;color:#9B1C1C}
        .steps{margin:0;padding-left:20px}.steps li{margin:4px 0}
        .badge{display:inline-block;border-radius:999px;padding:3px 10px;font-size:12px;font-weight:700}
        footer{margin-top:24px;text-align:center;font-size:12px;color:#64748B}
    </style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <a class="brand" href="{{ route('home') }}" aria-label="MedAlbumin"><span class="mark"><img src="{{ asset('images/medalbumin-mark.png') }}" alt="" width="24" height="28"></span><span>Med<b>Albumin</b></span></a>
        @yield('top')
    </div>
    @yield('content')
    <footer>
        <a href="{{ route('legal.terms') }}">Terms</a> · <a href="{{ route('legal.privacy') }}">Privacy</a> · <a href="https://t.me/mednexus_support">Help on Telegram</a><br>
        contact@medalbumin.com
    </footer>
</div>
<script>
/* Screenshot uploader: preview, type/size check, drag and drop. */
(function () {
    var drop = document.getElementById('drop'); if (!drop) return;
    var input = document.getElementById('shot'), empty = drop.querySelector('.empty'), filled = drop.querySelector('.filled'),
        img = document.getElementById('preview'), err = document.getElementById('ferr'), url = null;
    function fail(msg) { err.textContent = msg; err.hidden = false; clear(); }
    function clear() { input.value = ''; if (url) URL.revokeObjectURL(url); url = null; filled.hidden = true; empty.hidden = false; }
    function show() {
        var f = input.files && input.files[0]; err.hidden = true;
        if (!f) return clear();
        if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return fail('Choose a picture: JPG, PNG or WebP.');
        if (f.size > 5 * 1024 * 1024) return fail('That picture is larger than 5 MB. Take a smaller screenshot, or crop it.');
        if (url) URL.revokeObjectURL(url);
        url = URL.createObjectURL(f); img.src = url;
        document.getElementById('fname').textContent = f.name;
        document.getElementById('fsize').textContent = (f.size / 1024 / 1024 >= 1 ? (f.size / 1024 / 1024).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB') + ' · tap to change';
        empty.hidden = true; filled.hidden = false;
    }
    input.addEventListener('change', show);
    document.getElementById('remove').addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); err.hidden = true; clear(); });
    ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.remove('over'); }); });
    drop.addEventListener('drop', function (e) {
        e.preventDefault();
        if (e.dataTransfer && e.dataTransfer.files.length) { try { input.files = e.dataTransfer.files; } catch (x) {} show(); }
    });
    // One tap is enough: stop a double submit on slow connections.
    document.getElementById('payform').addEventListener('submit', function (e) {
        var b = this.querySelector('button[type=submit]'); if (b.disabled) { e.preventDefault(); return; }
        setTimeout(function () { b.disabled = true; b.textContent = 'Sending…'; }, 0);
    });
})();

document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]'); if (!b) return;
    var text = b.getAttribute('data-copy'), done = function () { b.classList.add('done'); b.textContent = 'Copied'; setTimeout(function () { b.classList.remove('done'); b.textContent = 'Copy'; }, 1800); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
    var t = document.createElement('textarea'); t.value = text; t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select();
    try { document.execCommand('copy'); done(); } catch (err) {} document.body.removeChild(t);
});
</script>
</body>
</html>
