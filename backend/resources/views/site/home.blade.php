@extends('site.layout')

@push('head')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'MobileApplication',
    'name' => 'MedAlbumin',
    'operatingSystem' => 'Android, iOS, Web',
    'applicationCategory' => 'EducationalApplication',
    'description' => 'Exam questions with explanations, past papers, mock exams and notes for residents, medical students and high school students in Ethiopia.',
    'inLanguage' => ['en', 'am'],
    'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'ETB'],
    'publisher' => ['@type' => 'Organization', 'name' => 'MedAlbumin', 'logo' => asset('images/medalbumin-mark.png'), 'url' => url('/')],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@section('content')
@php
    $fmt = fn ($n) => $n >= 1000 ? number_format(floor($n / 100) * 100).'+' : number_format($n);
    $play = config('medalbumin.play_store_url');
    $ios = config('medalbumin.app_store_url');
    $signup = route('webapp.login', ['mode' => 'signup']);
    $try = route('webapp.welcome');

    // One card per study category instead of the full department list.
    $byAudience = collect($departments)->groupBy(fn ($d) => $d['audience'] ?? 'medical');
    $paths = [
        ['resident', 'Residents', 'Specialty and residency exam prep', '10 specialties — internal medicine to radiology — each with its own questions, notes and videos.', 'hub-resident.jpg', 'specialties', 'bg-navy'],
        ['medical', 'Medical students', 'Exit and qualification exams', 'Past national papers with explanations, topic practice and a readiness score that tells you where you stand.', 'hub-medical.jpg', 'departments', 'bg-teal'],
        ['highschool', 'High school', 'Grade 9–12 and national exams', 'Pick your grade, then practise each subject with questions and short notes.', 'hub-highschool.jpg', 'subjects', 'bg-[#FFF0C3]'],
    ];
    $minPrice = $plans ? min(array_column($plans, 'price')) : null;
@endphp

{{-- Hero --}}
<section class="relative bg-navy overflow-hidden">
    <svg aria-hidden="true" class="absolute inset-x-0 bottom-10 w-full opacity-70" height="140" viewBox="0 0 1200 140" preserveAspectRatio="none">
        <path d="M0 90 H760 L790 60 L820 120 L855 10 L890 130 L920 90 H1200" fill="none" stroke="#1B4A8A" stroke-width="2"/>
    </svg>
    <div class="relative max-w-6xl mx-auto px-4 pt-14 pb-20 md:pt-20 md:pb-28 grid gap-12 md:grid-cols-[1.15fr_1fr] items-center">
        <div class="flex flex-col gap-6">
            <span class="self-start text-xs font-semibold px-3 py-1.5 rounded-full bg-navy-2 text-[#A3E4E8]">Residents · Medical students · High school</span>
            <h1 class="font-display text-[clamp(36px,5.6vw,60px)] leading-[1.05] font-semibold tracking-[-0.03em] text-page">Study smarter. Walk into your exam ready.</h1>
            <p class="text-lg text-haze max-w-xl">Exam-style questions with clear explanations, real past papers and timed mock exams — on your phone and your computer.</p>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ $signup }}" class="btn h-13 px-6 bg-accent text-navy hover:bg-white hover:text-navy rounded-2xl text-base font-semibold no-underline">Create a free account</a>
                <a href="{{ $try }}" class="btn h-13 px-6 border border-navy-4 text-page hover:bg-navy-2 hover:text-page rounded-2xl text-base no-underline">Try free questions <x-icon name="arrow-right" size="18"/></a>
            </div>
            <p class="text-sm text-haze-2">No card needed · Free questions in every category</p>
        </div>

        {{-- A question as it looks in the app --}}
        <div class="hidden md:flex justify-center" aria-hidden="true">
            <div class="w-[330px] rounded-[28px] bg-page p-5 shadow-[0_30px_80px_rgba(0,0,0,0.35)] flex flex-col gap-4">
                <div class="flex items-center justify-between">
                    <x-brand size="sm" />
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-amber-soft text-amber-ink">Mock · 42:10</span>
                </div>
                <div class="h-1.5 rounded-full bg-line overflow-hidden"><div class="h-full w-[38%] bg-teal rounded-full"></div></div>
                <p class="text-sm font-semibold leading-snug">A 58-year-old presents with crushing chest pain and ST elevation in II, III and aVF. Which artery is most likely occluded?</p>
                <div class="flex flex-col gap-2 text-sm">
                    <span class="rounded-xl border border-line bg-white px-3 py-2.5">A. Left anterior descending</span>
                    <span class="rounded-xl border-2 border-wrong bg-wrong-bg px-3 py-2 flex justify-between items-center">B. Left circumflex <x-icon name="x" size="16" class="text-wrong"/></span>
                    <span class="rounded-xl border-2 border-teal bg-teal-soft px-3 py-2 flex justify-between items-center font-semibold">C. Right coronary artery <x-icon name="check" size="16" class="text-teal"/></span>
                    <span class="rounded-xl border border-line bg-white px-3 py-2.5">D. Left main</span>
                </div>
                <p class="text-xs text-slate leading-relaxed bg-white border border-line rounded-xl p-3"><span class="font-semibold text-navy">Why:</span> II, III and aVF look at the inferior wall, which the right coronary artery supplies in most people.</p>
            </div>
        </div>
    </div>
</section>

{{-- Live numbers --}}
<section class="max-w-6xl mx-auto px-4 -mt-10 relative">
    <div class="card grid grid-cols-2 md:grid-cols-4 divide-x divide-divider">
        @foreach ([[$questions, 'questions with explanations'], [$papers, 'past exam papers'], [$notes + $videos, 'notes & video lessons'], [3, 'study categories']] as [$n, $label])
            <div class="px-5 py-6 flex flex-col gap-1"><span class="font-display text-3xl md:text-4xl font-bold tracking-[-0.03em]">{{ $fmt($n) }}</span><span class="text-sm text-muted">{{ $label }}</span></div>
        @endforeach
    </div>
</section>

{{-- Who it is for --}}
<section id="paths" class="max-w-6xl mx-auto px-4 pt-24 flex flex-col gap-10">
    <div class="flex flex-col gap-3 max-w-2xl">
        <span class="text-sm font-semibold text-teal">Who it’s for</span>
        <h2 class="font-display text-[clamp(28px,4vw,40px)] font-semibold tracking-[-0.03em] leading-tight">One app, built around your exam</h2>
        <p class="text-slate">Choose your category when you sign up. You only see what matters for your exam, and you can switch any time.</p>
    </div>
    <div class="grid gap-5 md:grid-cols-3">
        @foreach ($paths as [$key, $title, $tag, $text, $img, $unit, $tone])
            @php $group = $byAudience->get($key, collect())->where('questions', '>', 0); @endphp
            <a href="{{ $signup }}" class="group card overflow-hidden flex flex-col no-underline text-navy hover:text-navy hover:border-teal transition-colors">
                <div class="{{ $tone }} h-48 overflow-hidden"><img src="{{ asset('images/'.$img) }}" alt="" class="w-full h-full object-contain object-right-bottom" loading="lazy"></div>
                <div class="p-6 flex flex-col gap-2 flex-1">
                    <span class="text-xs font-semibold text-teal uppercase tracking-wide">{{ $tag }}</span>
                    <h3 class="font-display text-xl font-semibold">{{ $title }}</h3>
                    <p class="text-sm text-slate leading-relaxed flex-1">{{ $text }}</p>
                    <span class="mt-3 flex items-center justify-between text-sm">
                        <span class="text-muted">@if ($group->count()){{ $group->count() }} {{ $unit }} · {{ $fmt($group->sum('questions')) }} questions@else&nbsp;@endif</span>
                        <span class="font-semibold text-teal inline-flex items-center gap-1 group-hover:gap-2 transition-all">Start <x-icon name="arrow-right" size="16"/></span>
                    </span>
                </div>
            </a>
        @endforeach
    </div>
</section>

{{-- How it works --}}
<section id="features" class="mt-24 bg-white border-y border-line">
    <div class="max-w-6xl mx-auto px-4 py-20 grid gap-14 md:grid-cols-[1fr_1.3fr] items-start">
        <div class="flex flex-col gap-3 md:sticky md:top-24">
            <span class="text-sm font-semibold text-teal">How it works</span>
            <h2 class="font-display text-[clamp(28px,4vw,40px)] font-semibold tracking-[-0.03em] leading-tight">Practise, understand, then test yourself</h2>
            <p class="text-slate">The same steps top students follow, without the stacks of photocopies.</p>
            <a href="{{ $try }}" class="btn btn-primary self-start mt-3 no-underline">Try it now — free</a>
        </div>
        <ol class="flex flex-col gap-8">
            @foreach ([
                ['question', 'Practise by topic', 'Pick a department or subject and answer at your own pace. You see right away if you were right — and why.'],
                ['note', 'Learn from every answer', 'Each question has an explanation. Short notes'.($videos ? ' and video lessons' : '').' fill the gaps you find.'],
                ['timer', 'Sit a mock exam', 'Real past papers'.(($years['a'] ?? null) ? ' from '.$years['a'].'–'.$years['b'] : '').' under a timer, like exam day. Answers are revealed only when you submit.'],
                ['chart', 'Watch your progress', 'Your readiness score, streak and weak topics show you what to study next.'],
            ] as $i => [$icon, $title, $text])
                <li class="flex gap-5">
                    <span class="w-12 h-12 rounded-2xl bg-teal-soft text-teal flex items-center justify-center shrink-0"><x-icon :name="$icon" size="22"/></span>
                    <span class="flex flex-col gap-1.5">
                        <span class="text-xs font-semibold text-muted">Step {{ $i + 1 }}</span>
                        <span class="font-display text-lg font-semibold">{{ $title }}</span>
                        <span class="text-slate leading-relaxed">{{ $text }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </div>
</section>

{{-- Also included --}}
<section class="max-w-6xl mx-auto px-4 pt-20 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    @foreach ([
        ['cards', 'Flashcards', 'Spaced repetition brings each card back just before you forget it.'],
        ['download', 'Works offline', 'Download question packs and study on a weak connection.'],
        ['phone', 'Phone + computer', 'One account on 1 phone and 1 computer, with progress kept in sync.'],
        ['lang', 'English & አማርኛ', 'Use the app in English or Amharic.'],
    ] as [$icon, $title, $text])
        <div class="flex flex-col gap-2 p-1">
            <span class="text-teal"><x-icon :name="$icon" size="22"/></span>
            <span class="font-semibold">{{ $title }}</span>
            <span class="text-sm text-slate leading-relaxed">{{ $text }}</span>
        </div>
    @endforeach
</section>

{{-- Pricing, kept short: the full table lives on /pricing --}}
<section id="pricing" class="max-w-6xl mx-auto px-4 pt-24">
    <div class="rounded-[28px] bg-navy text-page p-8 md:p-12 grid gap-8 md:grid-cols-2 items-center">
        <div class="flex flex-col gap-3">
            <h2 class="font-display text-[clamp(26px,3.6vw,36px)] font-semibold tracking-[-0.03em] leading-tight">Start free. Get full access when you’re ready.</h2>
            <p class="text-haze">Every account starts with free questions in each category. Full access opens every question, paper, note and video.</p>
        </div>
        <div class="flex flex-col gap-4 md:items-end">
            @if ($minPrice)
                <span class="text-haze text-sm">Full access from</span>
                <span class="font-display text-4xl font-bold -mt-3">ETB {{ number_format($minPrice) }}</span>
            @endif
            <span class="flex flex-wrap gap-3">
                <a href="{{ $signup }}" class="btn bg-accent text-navy hover:bg-white hover:text-navy no-underline">Create a free account</a>
                <a href="{{ route('pricing') }}" class="btn border border-navy-4 text-page hover:bg-navy-2 hover:text-page no-underline">Compare plans</a>
            </span>
        </div>
    </div>
</section>

{{-- Get the app --}}
<section id="download" class="max-w-6xl mx-auto px-4 pt-20 flex flex-col md:flex-row md:items-center md:justify-between gap-6">
    <div class="flex flex-col gap-2">
        <h2 class="font-display text-2xl font-semibold tracking-[-0.02em]">Take it with you</h2>
        <p class="text-slate">Get the phone app, or <a href="{{ route('webapp.home') }}">open the web app</a> on your computer.</p>
    </div>
    <div class="flex flex-wrap gap-3">
        <a href="{{ $play ?: '#download' }}" class="btn h-14 px-5 bg-navy text-page hover:bg-navy-2 hover:text-page rounded-2xl no-underline" @if (! $play) aria-disabled="true" @endif>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.6 2.3c-.3.3-.4.7-.4 1.2v17c0 .5.1.9.4 1.2l9.5-9.7zM14.5 13.4l2.8 2.8-11 6.3c-.4.2-.9.3-1.3.2zM14.5 10.6 4.9 1c.4-.1.9 0 1.3.2l11 6.3zM18.6 8.3l2.7 1.6c.9.5.9 1.8 0 2.3l-2.7 1.5-3-3z"/></svg>
            <span class="flex flex-col items-start leading-tight"><span class="text-[10px] font-medium">{{ $play ? 'Get it on' : 'Coming soon to' }}</span><span>Google Play</span></span>
        </a>
        <a href="{{ $ios ?: '#download' }}" class="btn h-14 px-5 bg-navy text-page hover:bg-navy-2 hover:text-page rounded-2xl no-underline" @if (! $ios) aria-disabled="true" @endif>
            <svg width="20" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.4 12.6c0-2.6 2.1-3.8 2.2-3.9-1.2-1.8-3.1-2-3.7-2-1.6-.2-3.1.9-3.9.9-.8 0-2-.9-3.3-.9-1.7 0-3.3 1-4.2 2.5-1.8 3.1-.5 7.7 1.3 10.2.9 1.2 1.9 2.6 3.2 2.6 1.3-.1 1.8-.8 3.3-.8s2 .8 3.3.8c1.4 0 2.3-1.3 3.1-2.5 1-1.4 1.4-2.8 1.4-2.9-.1 0-2.7-1-2.7-4zM13.9 5c.7-.8 1.2-2 1-3.1-1 0-2.2.7-2.9 1.5-.6.7-1.2 1.9-1 3 1.1.1 2.2-.6 2.9-1.4z"/></svg>
            <span class="flex flex-col items-start leading-tight"><span class="text-[10px] font-medium">{{ $ios ? 'Download on the' : 'Coming soon to the' }}</span><span>App Store</span></span>
        </a>
    </div>
</section>

{{-- FAQ --}}
<section id="faq" class="max-w-3xl mx-auto px-4 pt-20 flex flex-col gap-3">
    <h2 class="font-display text-[clamp(28px,4vw,36px)] font-semibold tracking-[-0.03em] mb-2">Common questions</h2>
    @foreach ([
        ['Is MedAlbumin free?', 'Yes, to start. You can try free questions as a guest, and a free account gives you more in every category. Full access unlocks everything.'],
        ['Which exams does it cover?', 'Residency and specialty exams, the national medical exit (licensing) and qualification exams, and Grade 9–12 national exams.'],
        ['What is the difference between practice and mock exam?', 'Practice shows the answer and explanation after each question. A mock exam is timed like the real one and shows your score and answers only when you submit.'],
        ['How many devices can I use?', 'One account works on 1 phone or tablet and 1 computer. You can sign out an old device from the app at any time.'],
        ['Who writes the questions?', 'Questions and notes are prepared and reviewed by the MedAlbumin team. You can report any question you think is wrong and we will check it.'],
    ] as [$q, $a])
        <details class="card px-5 py-4 group">
            <summary class="font-semibold cursor-pointer list-none flex justify-between items-center gap-3">{{ $q }}<x-icon name="chevron-down" size="18" class="transition-transform group-open:rotate-180 shrink-0"/></summary>
            <p class="text-sm text-slate mt-3 leading-relaxed">{{ $a }}</p>
        </details>
    @endforeach
</section>
@endsection
