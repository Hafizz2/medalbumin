@props(['title' => null, 'bare' => false])
@php
    $user = auth()->user();
    $audience = $user?->audience;
    $audienceLabel = \App\Support\Audience::ALL[$audience ?? ''] ?? null;
    $nav = [
        ['webapp.home', 'Home', 'home'],
        ['webapp.progress', 'Progress', 'chart'],
        ['webapp.notes', 'Notes', 'note'],
        ['webapp.profile', 'Profile', 'user'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title ? $title.' · ' : '' }}MedAlbumin</title>
    <meta name="theme-color" content="#062A5E">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($user && ! $user->is_guest && config('services.webpush.public_key'))
        <meta name="vapid-key" content="{{ config('services.webpush.public_key') }}">
        <meta name="push-store" content="{{ route('webapp.push.store') }}">
        <meta name="push-remove" content="{{ route('webapp.push.destroy') }}">
    @endif
    <link rel="manifest" href="{{ route('webapp.manifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/medalbumin-mark.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/app-icon-192.png') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="MedAlbumin">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Geist:wght@400;500;600&family=Geist+Mono:wght@500&family=Noto+Sans+Ethiopic:wght@500;600&display=swap">
    @vite(['resources/css/app.css'])
    @livewireStyles
</head>
<body class="bg-page text-navy min-h-screen">
@if ($bare)
    {{ $slot }}
@else
    <div class="min-h-screen md:grid md:grid-cols-[240px_1fr]">
        {{-- Sidebar (computer) --}}
        <aside class="hidden md:flex flex-col gap-6 bg-navy text-white px-5 py-6 sticky top-0 h-screen">
            <a href="{{ route('webapp.home') }}" class="flex items-center gap-2.5 no-underline" wire:navigate>
                <span class="w-10 h-10 rounded-xl bg-white flex items-center justify-center"><img src="{{ asset('images/medalbumin-mark.png') }}" alt="" class="w-7 h-8 object-contain"></span>
                <span class="font-display text-xl font-bold"><span class="text-white">Med</span><span class="text-accent">Albumin</span></span>
            </a>
            @if ($audienceLabel)
                <a href="{{ route('webapp.hub') }}" class="text-xs rounded-full bg-navy-2 px-3 py-2 no-underline text-haze hover:text-white flex items-center justify-between" wire:navigate>
                    <span>{{ $audienceLabel }}</span><span aria-hidden="true">⇄</span>
                </a>
            @endif
            <nav class="flex flex-col gap-1">
                @foreach ($nav as [$route, $label, $icon])
                    <a href="{{ route($route) }}" wire:navigate
                       class="flex items-center gap-3 rounded-xl px-3 h-11 no-underline text-sm font-medium {{ request()->routeIs($route.'*') ? 'bg-navy-2 text-white' : 'text-haze hover:text-white hover:bg-navy-3' }}">
                        <x-icon :name="$icon" class="w-5 h-5"/>{{ $label }}
                    </a>
                @endforeach
            </nav>
            <div class="mt-auto text-xs text-haze-2">For exam study only — not a substitute for clinical judgement.</div>
        </aside>

        <main class="pb-24 md:pb-10">
            <div class="max-w-[1180px] mx-auto px-4 md:px-8 xl:px-10 pt-5 md:pt-8 flex flex-col gap-5">
                {{-- Top bar (phone-size browsers) --}}
                <div class="md:hidden flex items-center justify-between">
                    <x-brand size="sm" :href="route('webapp.home')" wire:navigate />
                    @if ($audienceLabel)
                        <a href="{{ route('webapp.hub') }}" class="text-xs rounded-full bg-chip px-3 py-1.5 no-underline font-semibold" wire:navigate>{{ $audienceLabel }} ⇄</a>
                    @endif
                </div>
                {{ $slot }}
            </div>
        </main>

        {{-- Bottom tabs (phone-size browsers) --}}
        {{-- Floating pill, icons only (labels stay for screen readers), like the phone app. --}}
        <nav class="md:hidden fixed left-1/2 -translate-x-1/2 bottom-[max(14px,env(safe-area-inset-bottom))] h-[60px] px-2 gap-1.5 rounded-full bg-white border border-navy/5 flex items-center shadow-[0_8px_24px_rgba(6,42,94,0.16)] z-40" aria-label="Main">
            @foreach ($nav as [$route, $label, $icon])
                @php $on = request()->routeIs($route.'*'); @endphp
                <a href="{{ route($route) }}" wire:navigate aria-label="{{ $label }}" @if ($on) aria-current="page" @endif
                   class="w-14 h-11 rounded-full flex items-center justify-center no-underline transition active:scale-90 {{ $on ? 'bg-navy text-white' : 'text-slate' }}">
                    <x-icon :name="$icon" class="w-[22px] h-[22px]"/>
                </a>
            @endforeach
        </nav>
    </div>
@endif

@livewireScripts
<script>
    // Questions and notes are paid content: no selecting, copying, dragging or right-click menu on them.
    ["copy", "cut", "contextmenu", "dragstart", "selectstart"].forEach((type) => document.addEventListener(type, (e) => {
        if (e.target instanceof Element && e.target.closest(".protect") && !e.target.closest("input, textarea, [contenteditable]")) e.preventDefault();
    }));
</script>
<script src="{{ asset('app-push.js') }}" defer></script>
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register('{{ asset('app-sw.js') }}', { scope: '/app' }).catch(() => {}));
    }
</script>
</body>
</html>
