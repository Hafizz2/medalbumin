@php $h = $home; @endphp
<div class="flex flex-col gap-5">
    @if ($error)<div class="rounded-2xl bg-warn-bg text-warn px-4 py-3 text-sm" role="alert">{{ $error }}</div>@endif

    {{-- Greeting first, on one line, for every category. --}}
    <h1 class="font-display text-2xl md:text-3xl font-semibold">{{ ['morning' => 'Good morning', 'afternoon' => 'Good afternoon', 'evening' => 'Good evening'][$h['greeting']] ?? 'Hello' }}{{ $h['first_name'] ? ', '.$h['first_name'] : '' }}</h1>

    @if ($plan['tier'] !== 'full')
        {{-- Slim free-questions row: ring, how many are left, Start. --}}
        @php $used = max(0, $plan['total'] - $plan['left']); $pct = $plan['total'] ? round($used / $plan['total'] * 100) : 0; $fc = 2 * M_PI * 16; @endphp
        <section class="card px-3 py-2.5 flex flex-wrap items-center gap-3 max-w-3xl" aria-label="Your free questions">
            <svg width="40" height="40" viewBox="0 0 40 40" class="shrink-0" aria-hidden="true">
                <circle cx="20" cy="20" r="16" fill="none" stroke="#E3F4F6" stroke-width="5"/>
                @if ($pct > 0)<circle cx="20" cy="20" r="16" fill="none" stroke="#017F8E" stroke-width="5" stroke-linecap="round" stroke-dasharray="{{ round($fc * $pct / 100, 1) }} {{ round($fc, 1) }}" transform="rotate(-90 20 20)"/>@endif
                <text x="20" y="24" text-anchor="middle" class="font-display" font-size="11" font-weight="700" fill="#062A5E">{{ $plan['left'] }}</text>
            </svg>
            <div class="flex-1 min-w-[150px]">
                <p class="text-sm font-semibold text-navy">{{ $plan['left'] > 0 ? $plan['left'].' free questions left' : 'Free questions done' }}</p>
                <p class="text-xs text-muted">
                    @if ($plan['tier'] === 'guest')
                        <a href="{{ route('webapp.login', ['mode' => 'signup']) }}" class="font-semibold text-teal">Create a free account</a>{{ $plan['more'] ? ' for '.$plan['more'].' more' : ' to save progress' }}
                    @else
                        {{ $used }} of {{ $plan['total'] }} answered · <a href="{{ route('pay.show') }}" class="font-semibold text-teal">Get full access</a>
                    @endif
                </p>
            </div>
            @if ($plan['left'] > 0)<button type="button" wire:click="startFree" class="btn btn-primary h-9 px-4 rounded-full text-sm">Start →</button>@endif
        </section>
    @endif

    @if ($audience === 'resident')
        @if (\App\Support\Features::on('match'))
            <a href="{{ route('webapp.match') }}" wire:navigate class="card p-4 flex items-center gap-3 no-underline hover:border-teal transition-colors">
                <span class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 bg-sky-bg text-sky"><x-icon name="pin" :size="20"/></span>
                <span class="flex-1 min-w-0"><span class="block font-semibold text-navy">Residency match</span><span class="block text-xs text-muted">See your chances per specialty and university</span></span>
                <x-icon name="chevron-right" size="16" class="text-muted"/>
            </a>
        @endif
        <div>
            <h2 class="h-section">Departments</h2>
            <p class="text-sm text-muted">Pick a department for its notes, questions and resources.</p>
        </div>
        @include('livewire.web._dept-grid', ['items' => $departments, 'href' => fn ($d) => route('webapp.department', $d['id'])])

    @elseif ($audience === 'highschool')
        <h2 class="h-section">{{ $grade ? 'Grade '.$grade : 'Which grade are you in?' }}</h2>
        <div class="grid grid-cols-4 gap-2 max-w-md" role="radiogroup" aria-label="Grade">
            @foreach (\App\Support\Audience::GRADES as $g)
                <button type="button" role="radio" aria-checked="{{ $grade === $g ? 'true' : 'false' }}" wire:click="setGrade({{ $g }})"
                        class="h-14 rounded-2xl font-display text-xl font-bold border {{ $grade === $g ? 'bg-navy text-white border-navy' : 'bg-white border-line' }}">{{ $g }}</button>
            @endforeach
        </div>
        @if ($grade)
            <div class="flex rounded-2xl bg-chip p-1 max-w-md" role="tablist">
                @foreach (['questions' => 'Questions', 'notes' => 'Notes'] as $m => $label)
                    <button type="button" role="tab" aria-selected="{{ $mode === $m ? 'true' : 'false' }}" wire:click="$set('mode', '{{ $m }}')" class="flex-1 h-10 rounded-xl text-sm {{ $mode === $m ? 'bg-white font-semibold' : 'text-slate' }}">{{ $label }}</button>
                @endforeach
            </div>
            @include('livewire.web._dept-grid', ['items' => $departments, 'href' => fn ($d) => $mode === 'notes' ? route('webapp.notes', ['department' => $d['id']]) : route('webapp.department', $d['id'])])
        @endif

    @else
        @php
            $r = $h['readiness'];
            $started = $r['status'] !== 'getting_started';
            $circ = 2 * M_PI * 42;
            $perDay = collect($h['week'])->map(fn ($d) => $d['answered'] ?? ($d['studied'] ? 1 : 0))->values();
            $max = max(1, $perDay->max());
            $spark = $perDay->map(fn ($v, $i) => round($i * (100 / 6), 1).','.round(26 - ($v / $max) * 22, 1))->implode(' ');
            $bank = $h['stats']['bank'] ?? null;
            $totalQuestions = collect($papers)->sum('questions');
        @endphp

        <header class="flex flex-col gap-2 max-w-3xl">
            <h1 class="font-display text-[clamp(22px,2.6vw,32px)] leading-[1.12] font-semibold tracking-[-0.01em]">
                @if ($started)
                    You’re <span class="text-teal">{{ $r['score'] }}% ready</span> for {{ $r['exam_label'] ?: 'your exam' }}.
                @else
                    Let’s find out <span class="text-teal">where you stand</span>.
                @endif
            </h1>
            <p class="text-sm text-slate">
                @if (! $started)
                    Answer 20 questions and your readiness score appears here.
                @elseif ($r['weak_areas'])
                    {{ number_format($h['stats']['answered']) }} questions answered. Your weakest area is {{ $r['weak_areas'][0] }}. A few focused sessions will lift your score.
                @else
                    {{ number_format($h['stats']['answered']) }} questions answered. Keep the streak going.
                @endif
            </p>
        </header>

        <section class="grid gap-3 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]" aria-label="Your progress">
            <div class="card p-5 flex items-center gap-5">
                <svg width="104" height="104" viewBox="0 0 104 104" class="shrink-0" role="img" aria-label="Readiness {{ $r['score'] }} percent">
                    <circle cx="52" cy="52" r="42" fill="none" stroke="#E3F4F6" stroke-width="12"/>
                    @if ($r['score'] > 0)<circle cx="52" cy="52" r="42" fill="none" stroke="#017F8E" stroke-width="12" stroke-linecap="round" stroke-dasharray="{{ round($circ * $r['score'] / 100, 1) }} {{ round($circ, 1) }}" transform="rotate(-90 52 52)"/>@endif
                </svg>
                <div class="flex flex-col gap-1 min-w-0">
                    <span class="text-xs text-muted">Exam readiness</span>
                    <span class="font-display text-[40px] leading-none font-semibold">{{ $r['score'] }}<span class="text-xl text-muted">%</span></span>
                    <span class="text-xs font-medium {{ ($r['trend'] ?? 0) < 0 ? 'text-warn' : 'text-teal' }}">
                        @if ($r['trend'] === null) ▲ Tracking your progress
                        @elseif ($r['trend'] >= 0) ▲ +{{ $r['trend'] }}% accuracy this month
                        @else ▼ {{ $r['trend'] }}% accuracy this month @endif
                    </span>
                    @if ($r['days_to_exam'] !== null)<span class="text-xs text-muted">{{ $r['days_to_exam'] }} days to {{ $r['exam_label'] }}</span>@endif
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div class="card p-4 flex flex-col gap-1.5">
                    <span class="text-xs text-muted">Accuracy</span>
                    <span class="font-display text-[28px] leading-none font-semibold">{{ $h['stats']['accuracy'] }}%</span>
                    <span class="text-[11px] text-muted">overall</span>
                    <span class="mt-auto h-1.5 rounded-full bg-teal-soft overflow-hidden"><span class="block h-full rounded-full bg-teal" style="width: {{ min(100, $h['stats']['accuracy']) }}%"></span></span>
                </div>
                <div class="card p-4 flex flex-col gap-1.5">
                    <span class="text-xs text-muted">Days in a row</span>
                    <span class="font-display text-[28px] leading-none font-semibold">{{ $h['stats']['streak'] }}</span>
                    <span class="text-[11px] text-muted">days</span>
                    <span class="mt-auto flex gap-1">@foreach ($h['week'] as $d)<span class="flex-1 h-1.5 rounded-full {{ $d['studied'] ? 'bg-[#F59E0B]' : 'bg-divider' }}" title="{{ $d['date'] }}"></span>@endforeach</span>
                </div>
                <div class="card p-4 flex flex-col gap-1.5">
                    <span class="text-xs text-muted">Done</span>
                    <span class="font-display text-[28px] leading-none font-semibold">{{ number_format(min($h['stats']['done'] ?? $h['stats']['answered'], $bank ?: PHP_INT_MAX)) }}</span>
                    <span class="text-[11px] text-muted">{{ $bank ? 'of '.number_format($bank) : 'questions' }}</span>
                    <svg viewBox="0 0 100 28" preserveAspectRatio="none" class="mt-auto w-full h-7" aria-hidden="true"><polyline points="{{ $spark }}" fill="none" stroke="#6D4AB8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/></svg>
                </div>
            </div>
        </section>

        <section class="grid gap-3 md:grid-cols-2">
            <div class="card p-5 flex flex-col gap-2">
                <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-sky">Resume</span>
                <h2 class="font-display text-xl font-semibold">Pick your next paper</h2>
                <p class="text-sm text-muted">Real past exams with an explanation for every question.</p>
                <a href="{{ route('webapp.papers') }}" wire:navigate class="btn btn-primary self-start mt-1 no-underline">Browse papers <x-icon name="chevron-right" size="16"/></a>
            </div>
            <div class="card p-5 flex flex-col gap-2">
                <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-sand">Daily challenge</span>
                <h2 class="font-display text-xl font-semibold">20 mixed questions</h2>
                <p class="text-sm text-muted">New ones plus the ones you got wrong before.</p>
                <button type="button" wire:click="challenge" wire:loading.attr="disabled" class="btn btn-light self-start mt-1">Start <x-icon name="chevron-right" size="16"/></button>
            </div>
        </section>

        @if ($papers)
            <section class="flex flex-col gap-3" aria-label="Library">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="h-section">Library</h2>
                    <span class="text-xs text-muted">{{ count($papers) }} papers · {{ number_format($totalQuestions) }} questions</span>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($papers as $p)
                        <button type="button" wire:click="openPaper({{ $p['id'] }})" class="card p-4 text-left flex flex-col gap-2 hover:border-teal transition-colors">
                            <span class="flex items-start justify-between gap-2">
                                <span class="font-display text-2xl font-semibold leading-none">{{ $p['year'] ?? '—' }}</span>
                                @if ($p['locked'])<x-icon name="lock" size="16" class="text-muted"/>@elseif ($p['in_progress'])<span class="badge badge-sky">In progress</span>@endif
                            </span>
                            <span class="text-sm font-semibold text-navy">{{ $p['name'] }}{{ $p['description'] ? ' · '.$p['description'] : '' }}</span>
                            <span class="h-1.5 rounded-full bg-chip overflow-hidden"><span class="block h-full bg-teal rounded-full" style="width: {{ $p['done_pct'] }}%"></span></span>
                            <span class="flex justify-between text-xs text-muted"><span>{{ $p['done_pct'] }}% done</span><span>{{ $p['questions'] }} questions{{ $p['best_pct'] !== null ? ' · best '.$p['best_pct'].'%' : '' }}</span></span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="grid gap-3 sm:grid-cols-2 {{ \App\Support\Features::on('match') ? 'xl:grid-cols-5' : 'xl:grid-cols-4' }}" aria-label="Study">
            @foreach ([
                [route('webapp.papers'), 'note', 'Past questions', 'By year, 2018–2025', 'bg-teal-soft text-teal'],
                [route('webapp.study'), 'book', 'Exams & topics', 'By subject and topic', 'bg-sky-bg text-sky'],
                [route('webapp.notes'), 'cards', 'Notes', 'Organised by subject', 'bg-sand-bg text-sand'],
                [route('webapp.progress'), 'chart', 'My progress', 'Scores by subject', 'bg-plum-bg text-plum'],
                ...(\App\Support\Features::on('match') ? [[route('webapp.match'), 'pin', 'Residency match', 'Your chances per university', 'bg-sky-bg text-sky']] : []),
            ] as [$url, $icon, $title, $sub, $tone])
                <a href="{{ $url }}" wire:navigate class="card p-4 flex items-center gap-3 no-underline hover:border-teal transition-colors">
                    <span class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 {{ $tone }}"><x-icon :name="$icon" :size="20"/></span>
                    <span class="flex-1 min-w-0"><span class="block font-semibold text-navy">{{ $title }}</span><span class="block text-xs text-muted">{{ $sub }}</span></span>
                </a>
            @endforeach
        </section>
    @endif

    @if ($announcements)
        <h2 class="h-section -mb-2">What’s new</h2>
        @php $webLinks = ['PastPapers' => 'webapp.papers', 'Notes' => 'webapp.notes', 'Progress' => 'webapp.progress', 'QuizBuilder' => 'webapp.study']; @endphp
        <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory pb-1 -mx-1 px-1" aria-label="Announcements">
            @foreach ($announcements as $a)
                <x-announcement-card class="snap-start shrink-0 w-[80%] sm:w-[380px]"
                    :title="$a['title']" :body="$a['body']" :action="$a['action_label']" :image="$a['image_url']" :tone="$a['tone']"
                    :href="isset($webLinks[$a['link'] ?? '']) ? route($webLinks[$a['link']]) : null" />
            @endforeach
        </div>
    @endif
    @include('livewire.web._mode-picker')
</div>
