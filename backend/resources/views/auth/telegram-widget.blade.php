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
    {{-- Telegram Login Widget: needs the bot's domain set with @BotFather /setdomain. --}}
    <div class="min-h-[48px] flex items-center justify-center">
        <script async src="https://telegram.org/js/telegram-widget.js?22"
                data-telegram-login="{{ $bot }}" data-size="large" data-radius="14" data-userpic="false"
                data-request-access="write" data-auth-url="{{ $authUrl }}"></script>
    </div>
    <a href="{{ $cancelUrl }}" class="text-sm text-muted">Cancel</a>
    <p class="text-xs text-muted">We get your Telegram name, username and ID, never your messages or contacts.</p>
</main>
</body>
</html>
