<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'MedAlbumin — Exam questions, past papers & mock exams')</title>
    <meta name="description" content="@yield('description', 'Exam questions with explanations, past papers, timed mock exams, notes and flashcards for residents, medical students and high school students in Ethiopia. In English and Amharic.')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta name="theme-color" content="#062A5E">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="MedAlbumin">
    <meta property="og:title" content="@yield('title', 'MedAlbumin — Connect Knowledge. Master Medicine.')">
    <meta property="og:description" content="@yield('description', 'Exam questions, past papers, mock exams and notes for residents, medical students and high school students.')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('images/medalbumin-mark.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" type="image/png" href="{{ asset('images/medalbumin-mark.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/medalbumin-mark.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Geist:wght@400;500;600&family=Geist+Mono:wght@500&family=Noto+Sans+Ethiopic:wght@500;600&display=swap">
    @vite(['resources/css/app.css'])
    @stack('head')
</head>
@php
    // ?embed=1: opened from inside the phone app (privacy, terms, delete account).
    // No site navigation there, so the app never leads to pricing or checkout (App Store 3.1.1, Play Payments).
    $embed = request()->boolean('embed');
@endphp
<body class="bg-page text-navy">
@unless ($embed)
<header class="sticky top-0 z-30 bg-page/90 backdrop-blur border-b border-line">
    <div class="max-w-6xl mx-auto px-4 h-16 flex items-center justify-between gap-4">
        <x-brand :href="route('home')" />
        <nav class="hidden md:flex items-center gap-6 text-sm font-medium">
            <a href="{{ route('home') }}#features" class="text-slate hover:text-navy no-underline">Features</a>
            <a href="{{ route('home') }}#paths" class="text-slate hover:text-navy no-underline">Who it’s for</a>
            <a href="{{ route('pricing') }}" class="no-underline {{ request()->routeIs('pricing') ? 'text-navy font-semibold' : 'text-slate hover:text-navy' }}">Pricing</a>
            <a href="{{ route('home') }}#faq" class="text-slate hover:text-navy no-underline">FAQ</a>
        </nav>
        <span class="flex items-center gap-2">
            @if (auth()->check() && ! auth()->user()->is_staff)
                <a href="{{ route('account') }}" class="btn btn-light btn-sm">My account</a>
                <a href="{{ route('webapp.home') }}" class="btn btn-primary btn-sm hidden sm:inline-flex">Open the app</a>
            @else
                <a href="{{ route('webapp.login') }}" class="btn btn-light btn-sm">Log in</a>
                <a href="{{ route('webapp.login', ['mode' => 'signup']) }}" class="btn btn-primary btn-sm">Sign up free</a>
            @endif
        </span>
    </div>
</header>
@endunless

@yield('content')

@unless ($embed)
<footer class="bg-navy text-haze-3 mt-20">
    <div class="max-w-6xl mx-auto px-4 py-12 grid gap-8 md:grid-cols-[2fr_1fr_1fr]">
        <div class="flex flex-col gap-3">
            <x-brand size="lg" :dark="true" />
            <span class="text-sm text-haze">Connect Knowledge. Master Medicine.</span>
            <span class="text-xs text-haze-2 max-w-sm">For exam study only — not a substitute for clinical judgement or national treatment guidelines.</span>
        </div>
        <div class="flex flex-col gap-2 text-sm">
            <span class="font-semibold text-white">Legal</span>
            <a href="{{ route('pricing') }}" class="text-haze hover:text-white no-underline">Pricing</a>
            <a href="{{ route('legal.privacy') }}" class="text-haze hover:text-white no-underline">Privacy policy</a>
            <a href="{{ route('legal.terms') }}" class="text-haze hover:text-white no-underline">Terms of use</a>
            <a href="{{ route('legal.delete-account') }}" class="text-haze hover:text-white no-underline">Delete my account</a>
        </div>
        <div class="flex flex-col gap-2 text-sm">
            <span class="font-semibold text-white">Help</span>
            <a href="{{ config('services.support.telegram') }}" class="text-haze hover:text-white no-underline" rel="noopener">Telegram support</a>
            <a href="mailto:{{ config('services.support.email') }}" class="text-haze hover:text-white no-underline">{{ config('services.support.email') }}</a>
        </div>
    </div>
    <div class="border-t border-navy-4 py-5 text-center text-xs text-haze-2">© {{ date('Y') }} MedAlbumin. All rights reserved.</div>
</footer>
@endunless
</body>
</html>
