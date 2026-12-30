@php
    $cats = [
        ['Residents & specialists', 'Departments from Internal Medicine to Radiology.', 'bg-navy text-white', 'text-haze', 'images/hub-resident.svg'],
        ['Medical students', 'Exams and topics, past questions and notes.', 'bg-teal text-white', 'text-teal-soft', 'images/hub-medical.svg'],
        ['High school students', 'Grade 9–12 notes and questions, by subject.', 'bg-sand-bg text-navy', 'text-sand', 'images/hub-highschool.svg'],
    ];
    $stats = [
        [($counts['questions'] ?? 0) ? number_format($counts['questions']).'+' : '—', 'Practice questions'],
        [($counts['exam_years'] ?? 0) ?: '—', 'Exam years'],
        [($counts['subjects'] ?? 0) ?: '—', 'Departments & subjects'],
    ];
@endphp
{{-- The same first screen as the phone app: try free questions, create an account, or log in. --}}
<div class="min-h-screen flex flex-col">
    <header class="px-5 md:px-10 pt-5 flex items-center justify-between">
        <x-brand :href="route('webapp.welcome')" />
        <a href="{{ route('webapp.login') }}" class="text-sm font-semibold text-navy no-underline">Log in</a>
    </header>

    <main class="flex-1 w-full max-w-5xl mx-auto px-5 md:px-10 py-8 md:py-12 grid gap-8 md:grid-cols-[1.1fr_1fr] md:items-center">
        <section class="flex flex-col gap-5">
            <h1 class="font-display text-4xl md:text-5xl leading-[1.05] tracking-tight text-navy">Study with focus.<br><span class="text-teal">Pass with confidence.</span></h1>
            <p class="text-slate text-base md:text-lg">Questions, notes and past exams for residents, medical students and high school students in Ethiopia.</p>

            <div class="grid grid-cols-3 gap-2">
                @foreach ($stats as [$value, $label])
                    <div class="card px-3 py-3 text-center">
                        <div class="font-display text-xl font-semibold text-navy">{{ $value }}</div>
                        <div class="text-[11px] text-muted leading-tight mt-0.5">{{ $label }}</div>
                    </div>
                @endforeach
            </div>

            <div class="flex flex-col gap-3">
                @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-3" role="alert">{{ $error }}</div>@endif
                <button type="button" wire:click="tryFree" wire:loading.attr="disabled" class="btn btn-primary h-13 text-base">
                    <span wire:loading.remove wire:target="tryFree">Try {{ $free }} free questions</span>
                    <span wire:loading wire:target="tryFree">Opening…</span>
                </button>
                <p class="text-xs text-muted text-center -mt-1">No account needed. Your answers are kept if you sign up later.</p>
                <a href="{{ route('webapp.login', ['mode' => 'signup']) }}" class="btn btn-light no-underline">Create a free account</a>
                <p class="text-sm text-slate text-center">I already have an account · <a href="{{ route('webapp.login') }}" class="font-semibold text-teal">Log in</a></p>
            </div>
        </section>

        <section class="flex flex-col gap-3" aria-label="Categories">
            @foreach ($cats as [$title, $sub, $tone, $soft, $art])
                <div class="rounded-[22px] overflow-hidden {{ $tone }} flex items-stretch shadow-sm">
                    <div class="flex-1 p-4 flex flex-col justify-center gap-1">
                        <span class="font-display text-lg font-semibold">{{ $title }}</span>
                        <span class="text-sm {{ $soft }}">{{ $sub }}</span>
                    </div>
                    <img src="{{ asset($art) }}" alt="" class="w-28 object-contain object-bottom self-end" loading="lazy">
                </div>
            @endforeach
            <div class="flex flex-wrap gap-2 text-xs pt-1">
                @foreach (['Every answer explained', 'Find your weak areas', 'Same account as the phone app'] as $chip)
                    <span class="rounded-full bg-chip px-3 py-1.5 text-slate">✓ {{ $chip }}</span>
                @endforeach
            </div>
        </section>
    </main>

    <footer class="px-5 md:px-10 pb-6 text-xs text-muted flex flex-wrap gap-x-3 gap-y-1 justify-center">
        <span>One account works on 1 phone and 1 computer.</span>
        <span>For exam study, not medical advice.</span>
        <a href="{{ route('legal.privacy') }}">Privacy</a>
        <a href="{{ route('legal.terms') }}">Terms</a>
    </footer>
</div>
