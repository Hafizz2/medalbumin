<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="origin">
    <title>Continue with Telegram · MedAlbumin</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-page flex items-center justify-center p-6">
<main class="card card-pad max-w-sm w-full flex flex-col items-center text-center gap-4">
    <x-brand size="lg" />
    <div>
        <h1 class="font-display text-2xl font-semibold">Continue with Telegram</h1>
        <p class="text-sm text-muted mt-1">Tap the button and confirm in Telegram. Allow MedAlbumin to message you to get your account updates there.</p>
    </div>

    {{-- Our own button instead of Telegram's iframe widget (which can render cropped). It opens the same
         Telegram confirmation window through Telegram.Login.auth and returns the same signed fields to
         the callback. Needs the bot's domain set with @BotFather /setdomain → medalbumin.com. --}}
    <button type="button" id="tg-login" disabled
            class="w-full h-12 rounded-[14px] inline-flex items-center justify-center gap-2.5 text-white font-semibold text-[15px] transition-opacity disabled:opacity-60"
            style="background:#2AABEE">
        <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none">
            <path d="M21.4 4.2 2.9 11.3c-1 .4-1 1.6.1 1.9l4.6 1.4 1.8 5.6c.2.7 1.1.9 1.6.4l2.6-2.4 4.7 3.5c.6.4 1.4.1 1.6-.6l3.2-15.1c.2-1-.7-1.8-1.7-1.4Z" fill="#fff"/>
            <path d="m9.6 14.4 8.1-6.8-9.9 6.1" fill="#C8E8FA"/>
        </svg>
        <span id="tg-label">Log in with Telegram</span>
    </button>
    <p id="tg-error" class="text-sm text-stop hidden" role="alert"></p>

    <a href="{{ $cancelUrl }}" class="text-sm text-muted">Cancel</a>
    <p class="text-xs text-muted">We get your Telegram name, username and ID, never your messages or contacts.</p>
</main>

<script src="https://telegram.org/js/telegram-widget.js?22"></script>
<script>
(function () {
    var button = document.getElementById('tg-login');
    var error = document.getElementById('tg-error');
    var authUrl = @json($authUrl);
    var botId = @json($botId);

    function fail(text) {
        error.textContent = text;
        error.classList.remove('hidden');
        button.disabled = false;
    }

    if (!window.Telegram || !Telegram.Login || !botId) {
        fail('Telegram could not load. Check your connection and try again.');
        button.disabled = true;
        return;
    }
    button.disabled = false;

    button.addEventListener('click', function () {
        error.classList.add('hidden');
        button.disabled = true;
        Telegram.Login.auth({ bot_id: botId, request_access: 'write' }, function (user) {
            if (!user) {
                fail('Telegram sign-in was cancelled. Tap the button to try again.');
                return;
            }
            // Same fields Telegram's own widget sends; the server checks the signature.
            var query = Object.keys(user).map(function (k) {
                return encodeURIComponent(k) + '=' + encodeURIComponent(user[k]);
            }).join('&');
            window.location.href = authUrl + (authUrl.indexOf('?') === -1 ? '?' : '&') + query;
        });
    });
})();
</script>
</body>
</html>
