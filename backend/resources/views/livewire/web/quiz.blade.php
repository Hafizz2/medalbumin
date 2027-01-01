<div class="protect flex flex-col gap-5">
    <div class="flex items-center justify-between gap-3">
        @if ($review)
            <button type="button" class="text-sm text-teal" wire:click="backToResult">← Result</button>
        @else
            @if ($live && $mock && ($session['can_pause'] ?? false))
                {{-- Your own mock exam: save it for later (timer stops) or end it now. --}}
                <div x-data="{ open: false }" class="relative">
                    <button type="button" class="text-sm text-teal" @click="open = true">← Leave</button>
                    <div x-show="open" x-cloak class="fixed inset-0 z-50 bg-navy/40 flex items-end md:items-center justify-center p-4" @click.self="open = false" @keydown.escape.window="open = false">
                        <div class="card p-5 w-full max-w-sm flex flex-col gap-3" role="dialog" aria-modal="true" aria-labelledby="leave-title">
                            <h2 id="leave-title" class="font-display text-lg font-semibold">Leave the mock exam?</h2>
                            <p class="text-sm text-slate">Save it to continue later: the timer stops and your answers are kept. You can come back to it as a mock exam or in study mode.</p>
                            <button type="button" class="btn btn-primary" wire:click="saveAndLeave">Save and leave</button>
                            <button type="button" class="btn btn-light" wire:click="finish" @click="open = false">End exam and see my score</button>
                            <button type="button" class="text-sm text-muted" @click="open = false">Keep going</button>
                        </div>
                    </div>
                </div>
            @else
                <a href="{{ route('webapp.home') }}" wire:navigate class="text-sm text-teal no-underline" @if ($live && $mock) wire:confirm="Leave the exam? The timer keeps running; you can come back to it." @endif>← Leave</a>
            @endif
        @endif
        <span class="flex items-center gap-2 min-w-0">
            @if ($mock)<span class="text-[11px] font-semibold rounded-full bg-navy text-white px-2 py-0.5 shrink-0">Mock exam</span>@endif
            <span class="text-sm text-muted truncate">{{ $session['title'] }}</span>
        </span>
        @if ($live && $mock && $session['seconds_left'] !== null)
            {{-- Countdown. wire:ignore keeps it ticking across updates; at zero the exam is submitted. --}}
            <span wire:ignore x-data="{ left: {{ (int) $session['seconds_left'] }}, t: null,
                    fmt(s) { const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0') },
                    init() { this.t = setInterval(() => { if (this.left > 0) { this.left-- } else { clearInterval(this.t); $wire.timeUp() } }, 1000) } }"
                  :class="left < 300 ? 'bg-wrong-bg text-wrong' : 'bg-chip text-navy'"
                  class="mono text-sm font-semibold rounded-full px-3 py-1 flex items-center gap-1.5 shrink-0" role="timer" aria-label="Time left">
                <x-icon name="timer" size="15"/><span x-text="fmt(left)"></span>
            </span>
        @else
            <span class="w-10"></span>
        @endif
    </div>
    @if ($result && ! $review)
        <section class="rounded-3xl bg-navy text-white p-6 flex flex-col gap-4">
            <span class="text-sm text-haze-3">Result</span>
            <span class="font-display text-5xl {{ $result['passed'] ? 'text-accent' : 'text-amber' }}">{{ $result['score_pct'] }}%</span>
            <span class="text-haze">{{ $result['correct'] }} of {{ $result['total'] }} correct · pass mark {{ $result['pass_mark'] }}%</span>
        </section>
        @if (count($result['by_system']))
            <div class="card overflow-hidden">
                @foreach ($result['by_system'] as $s)
                    <div class="flex items-center gap-3 px-5 min-h-[52px] border-t border-divider first:border-t-0 text-sm">
                        <span class="flex-1">{{ $s['name'] }}</span><span class="mono">{{ $s['correct'] }}/{{ $s['total'] }}</span><span class="w-12 text-right font-semibold">{{ $s['pct'] }}%</span>
                    </div>
                @endforeach
            </div>
        @endif
        @if (auth()->user()->is_guest)
            <section class="card p-5 flex flex-col gap-2" aria-label="Save your progress">
                <h2 class="font-display text-xl font-semibold">Keep your score — create a free account</h2>
                <p class="text-sm text-muted">Your answers and this score move to your new account, and you get {{ max(0, app(\App\Services\ContentAccess::class)->freeQuestionLimit() - app(\App\Services\ContentAccess::class)->guestQuestionLimit()) }} more free questions. The same account works in the MedAlbumin app.</p>
                <a href="{{ route('webapp.login', ['mode' => 'signup']) }}" class="btn btn-primary no-underline self-start">Create a free account</a>
            </section>
        @endif
        <div class="flex flex-wrap gap-2">
            @if ($canReview)<button type="button" class="btn btn-primary" wire:click="startReview">Review answers</button>@endif
            <a href="{{ route('webapp.home') }}" wire:navigate class="btn btn-light no-underline">Back to home</a>
        </div>
    @elseif ($question)
        @php
            $revealed = isset($question['correct_option']);
            $selected = $question['selected'] ?? null;
            $answeredCount = collect($questions)->where('answered', true)->count();
            $allowBack = ($session['allow_back'] ?? true) || ! $live;
        @endphp
        <div class="grid gap-5 lg:grid-cols-[1fr_260px] lg:items-start">
            <div class="flex flex-col gap-4 min-w-0">
                <div class="flex items-center gap-3">
                    <span class="text-sm font-semibold whitespace-nowrap">Question {{ $index + 1 }} of {{ $count }}</span>
                    <span class="flex-1 h-1.5 rounded-full bg-chip overflow-hidden"><span class="block h-full {{ $mock ? 'bg-navy' : 'bg-teal' }}" style="width: {{ round(($index + 1) / max(1, $count) * 100) }}%"></span></span>
                    @if ($mock && $live)
                        <button type="button" wire:click="toggleFlag({{ $question['id'] }})" aria-pressed="{{ ($row['is_flagged'] ?? false) ? 'true' : 'false' }}"
                                class="text-sm font-semibold rounded-full px-3 py-1 flex items-center gap-1.5 {{ ($row['is_flagged'] ?? false) ? 'bg-amber-soft text-amber-ink' : 'bg-chip text-slate' }}">
                            <x-icon name="flag" size="14"/>{{ ($row['is_flagged'] ?? false) ? 'Flagged' : 'Flag' }}
                        </button>
                    @endif
                </div>

                @if ($live && ! $mock && ($session['started_as'] ?? null) === 'timed')
                    <p class="rounded-2xl bg-amber-soft text-amber-ink text-sm px-4 py-2.5 flex items-center gap-2" role="status"><x-icon name="timer" size="16"/>You started this as a mock exam. It’s now in study mode: answers show after each question.</p>
                @endif
                <article class="card p-4 md:p-6 flex flex-col gap-3">
                    <span class="text-xs text-muted">{{ $question['breadcrumb'] }}</span>
                    <div class="text-[15px] md:text-base leading-relaxed">{!! nl2br(e($question['stem'])) !!}</div>
                    @if ($question['image'])<img src="{{ $question['image']['url'] }}" alt="{{ $question['image']['caption'] }}" class="rounded-2xl max-h-80 object-contain bg-page">@endif
                    <div class="flex flex-col gap-1.5" role="radiogroup" aria-label="Answers">
                        @foreach ($question['options'] as $o)
                            @php
                                $isRight = $revealed && $o['key'] === $question['correct_option'];
                                $isWrongPick = $revealed && $o['key'] === $selected && ! $isRight;
                                $isPicked = $o['key'] === $selected;
                                $tone = $isRight ? 'border-teal bg-teal-soft' : ($isWrongPick ? 'border-wrong bg-wrong-bg' : ($isPicked ? 'border-navy bg-chip' : 'border-line bg-white hover:border-navy'));
                                $badge = $isRight ? 'bg-teal text-white' : ($isWrongPick ? 'bg-wrong text-white' : ($isPicked ? 'bg-navy text-white' : 'bg-page'));
                                $canPick = $live && (! $revealed) && ($mock || ! $selected);
                            @endphp
                            <button type="button" role="radio" aria-checked="{{ $isPicked ? 'true' : 'false' }}" wire:key="opt-{{ $question['id'] }}-{{ $o['key'] }}"
                                    @if ($canPick) wire:click="choose({{ $question['id'] }}, '{{ $o['key'] }}')" @else disabled @endif
                                    aria-label="{{ $o['label'] }}. {{ strip_tags($o['text']) }}{{ $isRight ? ', correct answer' : ($isWrongPick ? ', your answer, wrong' : ($isPicked ? ', your answer' : '')) }}"
                                    class="text-left rounded-xl border-[1.5px] px-2.5 py-2 flex gap-2.5 items-center text-sm transition-colors {{ $tone }}">
                                <span class="w-7 h-7 shrink-0 rounded-lg flex items-center justify-center font-semibold text-xs {{ $badge }}">
                                    @if ($isRight)<x-icon name="check" size="16" stroke="2.8"/>@elseif ($isWrongPick)<x-icon name="x" size="16" stroke="2.8"/>@else{{ $o['label'] }}@endif
                                </span>
                                <span class="flex-1">{{ $o['text'] }}</span>
                                @if ($revealed && $o['pick_pct'] !== null)<span class="text-xs text-muted">{{ $o['pick_pct'] }}%</span>@endif
                            </button>
                        @endforeach
                    </div>
                    @if ($revealed)
                        @php $rightLabel = collect($question['options'])->firstWhere('key', $question['correct_option'])['label'] ?? $question['correct_option']; @endphp
                        <p class="font-display text-lg font-semibold {{ $selected === null ? 'text-slate' : ($selected === $question['correct_option'] ? 'text-teal' : 'text-wrong') }}" aria-live="polite">
                            {{ $selected === null ? 'Not answered · Answer is '.$rightLabel : ($selected === $question['correct_option'] ? 'Correct — well done' : 'Not quite · Answer is '.$rightLabel) }}
                        </p>
                        @if ($question['explanation'] ?? null)
                            <div class="rounded-2xl bg-teal-wash p-4 text-sm leading-relaxed"><strong class="block mb-1">Explanation</strong>{!! nl2br(e($question['explanation'])) !!}</div>
                        @endif
                    @elseif ($mock && $live)
                        <p class="text-xs text-muted">You can change your answer until you submit. Answers and explanations show after the exam.</p>
                    @endif
                </article>
                @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-3" role="alert">{{ $error }}</div>@endif

                <div class="flex gap-2">
                    <button type="button" class="btn btn-light" wire:click="go({{ $index - 1 }})" @disabled($index === 0 || ! $allowBack)>Previous</button>
                    @if ($index + 1 < $count)
                        <button type="button" class="btn btn-primary flex-1" wire:click="go({{ $index + 1 }})">Next</button>
                    @elseif ($live)
                        @php $unanswered = $count - $answeredCount; @endphp
                        <button type="button" class="btn btn-primary flex-1" wire:click="finish"
                                wire:confirm="{{ $mock ? ($unanswered ? "You have {$unanswered} unanswered ".($unanswered === 1 ? 'question' : 'questions').'. Submit the exam now?' : 'Submit the exam and see your score?') : 'Finish and see your score?' }}">{{ $mock ? 'Submit exam' : 'Finish' }}</button>
                    @else
                        <button type="button" class="btn btn-primary flex-1" wire:click="backToResult">Back to result</button>
                    @endif
                </div>
            </div>

            {{-- Question map: jump around, see what's answered, flagged, right or wrong. --}}
            @if ($mock || ! $live)
                <aside class="card card-pad flex flex-col gap-3 lg:sticky lg:top-6" aria-label="Questions">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold">Questions</h2>
                        <span class="text-xs text-muted">{{ $answeredCount }}/{{ $count }} answered</span>
                    </div>
                    <div class="grid grid-cols-8 lg:grid-cols-5 gap-1.5">
                        @foreach ($questions as $i => $q)
                            @php
                                $done = $q['answered'];
                                $cell = ! $live && $q['is_correct'] !== null
                                    ? ($q['is_correct'] ? 'bg-teal text-white' : ($done ? 'bg-wrong text-white' : 'bg-chip text-slate'))
                                    : ($done ? 'bg-navy text-white' : 'bg-page text-slate');
                            @endphp
                            <button type="button" wire:click="go({{ $i }})" @disabled($live && ! $allowBack && $i < $index)
                                    class="relative h-9 rounded-lg text-xs font-semibold mono {{ $cell }} {{ $i === $index ? 'ring-2 ring-offset-1 ring-teal' : '' }}"
                                    aria-label="Question {{ $i + 1 }}{{ $done ? ', answered' : '' }}{{ $q['is_flagged'] ? ', flagged' : '' }}">
                                {{ $i + 1 }}
                                @if ($q['is_flagged'])<span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-amber border-2 border-white"></span>@endif
                            </button>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-muted">
                        @if ($live)
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-navy"></span>Answered</span>
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-page border border-line"></span>Not yet</span>
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-amber"></span>Flagged</span>
                        @else
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-teal"></span>Right</span>
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-wrong"></span>Wrong</span>
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-chip"></span>Skipped</span>
                        @endif
                    </div>
                </aside>
            @endif
        </div>
    @else
        <p class="text-sm text-muted">This quiz has no questions.</p>
    @endif
</div>
