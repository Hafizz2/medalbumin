@php
    $tierCls = fn ($t) => ['likely' => 'bg-teal-soft text-teal', 'possible' => 'bg-amber-soft text-amber-ink', 'reach' => 'bg-wrong-bg text-wrong'][$t] ?? 'bg-chip text-slate';
    $compLabel = ['low' => 'Low competition', 'medium' => 'Medium', 'high' => 'High', 'very_high' => 'Very high'];
@endphp
<div class="flex flex-col gap-6">
    <header class="flex flex-col gap-1">
        <a href="{{ route('webapp.home') }}" wire:navigate class="text-sm text-teal no-underline">← Home</a>
        <h1 class="font-display text-3xl font-semibold">Residency match</h1>
        <p class="text-sm text-muted">Enter your exam score, pick specialties and see your chances at each university from past placement results.</p>
    </header>

    @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-4">{{ $error }}</div>@endif

    {{-- Step 1: score --}}
    <form wire:submit="saveScore" class="card card-pad flex flex-col gap-4">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-display text-lg font-semibold"><span class="text-teal mr-1">1</span> Your score</h2>
            @if ($hasScore)<span class="text-sm">Final score <strong class="font-display text-xl">{{ number_format($profile['final_score'], 1) }}</strong></span>@endif
        </div>
        <div class="flex flex-wrap items-end gap-4">
            <label class="label w-40">Exam score (0–100)<input type="number" step="0.1" min="0" max="100" class="field" wire:model="raw_score">@error('raw_score')<span class="error">{{ $message }}</span>@enderror</label>
            <label class="flex items-center gap-2 text-sm h-11"><input type="checkbox" class="accent-teal w-4 h-4" wire:model="is_female"> Female (+{{ (float) $profile['rules']['female_bonus_pct'] }}%)</label>
            <label class="flex items-center gap-2 text-sm h-11"><input type="checkbox" class="accent-teal w-4 h-4" wire:model="has_managerial"> Managerial experience (+{{ (float) $profile['rules']['managerial_bonus_pct'] }}%)</label>
            <button class="btn btn-primary">{{ $hasScore ? 'Update' : 'See my chances' }}</button>
        </div>
        @if ($profile['predicted'])<span class="text-xs text-muted">From your last {{ $profile['predicted']['from_mocks'] }} mock exams you score about {{ $profile['predicted']['score'] }}%.</span>@endif
    </form>

    @if ($hasScore)
        @if (! $profile['has_data'])
            <div class="card card-pad text-sm text-muted">Placement results from past years are not loaded yet. Check back soon.</div>
        @elseif ($chances)
            {{-- Step 3: chances for one specialty --}}
            <section class="card card-pad flex flex-col gap-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold"><span class="text-teal mr-1">3</span> {{ $chances['specialty']['name'] }}</h2>
                    <button type="button" class="btn btn-light btn-sm" wire:click="$set('specialty', null)">← All specialties</button>
                </div>
                <p class="text-sm text-slate">You are likely to match at <strong>{{ $chances['likely'] }}</strong> of {{ count($chances['universities']) }} universities. Pick up to {{ $chances['max'] }}, in your order of preference.</p>
                <div class="flex flex-col divide-y divide-divider">
                    @foreach ($chances['universities'] as $u)
                        @php $rank = array_search($u['university_id'], $picked); @endphp
                        <button type="button" wire:key="u-{{ $u['university_id'] }}" wire:click="togglePick({{ $u['university_id'] }}, {{ $chances['max'] }})" class="flex items-center gap-4 py-3 text-left cursor-pointer">
                            <span class="w-7 h-7 rounded-full border-2 flex items-center justify-center text-xs font-bold shrink-0 {{ $rank !== false ? 'bg-navy border-navy text-white' : 'border-line' }}">{{ $rank !== false ? $rank + 1 : '' }}</span>
                            <span class="flex flex-col flex-1 min-w-0"><span class="font-semibold truncate">{{ $u['name'] }}</span><span class="text-xs text-muted">{{ $u['seats'] }} seats · last cut-off {{ collect($u['cutoffs'])->filter()->last() ?? '—' }}</span></span>
                            <span class="text-xs font-semibold px-2.5 py-1 rounded-full {{ $tierCls($u['tier']) }}">{{ $u['chance'] }}%</span>
                        </button>
                    @endforeach
                </div>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs text-muted">{{ $chances['disclaimer'] }}</span>
                    <button type="button" class="btn btn-primary" wire:click="saveChoices" @disabled(! $picked)>Save to my list</button>
                </div>
            </section>
        @else
            {{-- Step 2: specialties --}}
            <section class="flex flex-col gap-3">
                <h2 class="font-display text-lg font-semibold"><span class="text-teal mr-1">2</span> Pick a specialty <span class="text-sm font-sans font-normal text-muted">· up to {{ $specialties['max'] }}</span></h2>
                <div class="grid gap-3 grid-cols-[repeat(auto-fill,minmax(240px,1fr))]">
                    @foreach ($specialties['data'] as $s)
                        <button type="button" wire:key="s-{{ $s['id'] }}" wire:click="openSpecialty({{ $s['id'] }})" class="card px-4 py-4 flex flex-col gap-1.5 text-left hover:border-teal cursor-pointer">
                            <span class="font-semibold">{{ $s['name'] }}</span>
                            <span class="text-xs text-muted">{{ $compLabel[$s['competition']] ?? '' }} · {{ $s['seats'] }} seats</span>
                            @if ($s['lowest_matched'] !== null)
                                <span class="text-xs {{ $s['above_last_year'] ? 'text-teal' : 'text-amber-ink' }}">Lowest matched last year {{ $s['lowest_matched'] }} · {{ $s['above_last_year'] ? 'you are above it' : 'you are '.abs($s['gap']).' below' }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- My list --}}
        @if ($list && count($list['groups']))
            <section class="card card-pad flex flex-col gap-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold">My choice list</h2>
                    <span class="text-sm">Chance to match somewhere <strong class="font-display text-xl">{{ $list['overall_chance'] }}%</strong></span>
                </div>
                @foreach ($list['groups'] as $g)
                    <div class="flex flex-col gap-2" wire:key="g-{{ $g['specialty']['id'] }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">{{ $g['order'] }}. {{ $g['specialty']['name'] }}</span>
                            <span class="flex gap-2"><button type="button" class="btn btn-light btn-sm" wire:click="openSpecialty({{ $g['specialty']['id'] }})">Edit</button><button type="button" class="btn btn-light btn-sm" wire:click="removeSpecialty({{ $g['specialty']['id'] }})" wire:confirm="Remove {{ $g['specialty']['name'] }} from your list?">Remove</button></span>
                        </div>
                        @foreach ($g['items'] as $i)
                            <div class="flex items-center justify-between gap-3 text-sm pl-4"><span>{{ $i['rank'] }}. {{ $i['name'] }}</span><span class="text-xs font-semibold px-2.5 py-1 rounded-full {{ $tierCls($i['tier']) }}">{{ $i['chance'] }}%</span></div>
                        @endforeach
                        @unless ($g['has_safe_option'])<span class="text-xs text-amber-ink pl-4">Add a university where your chance is 70% or more, as a safe option.</span>@endunless
                    </div>
                @endforeach
                <span class="text-xs text-muted">{{ $list['disclaimer'] }}</span>
            </section>
        @endif
    @endif
</div>
