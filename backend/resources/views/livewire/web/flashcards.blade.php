{{-- Flashcards: same decks and spaced-repetition reviews as the phone app. --}}
<div class="protect flex flex-col gap-5 max-w-3xl">
    @if (! $study)
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold">Flashcards</h1>
                <p class="text-sm text-muted mt-1">{{ number_format($decks['total_cards']) }} cards · {{ count($decks['data']) }} decks · {{ $decks['due_today'] }} due today</p>
            </div>
            <button type="button" class="btn btn-light btn-sm" wire:click="fromMistakes">+ Cards from my mistakes</button>
        </div>
        @if ($message)<p class="rounded-2xl bg-teal-soft text-teal-ink text-sm px-4 py-3" role="status">{{ $message }}</p>@endif

        @if ($decks['due_today'] > 0)
            <button type="button" class="btn btn-primary self-start" wire:click="start(0)">Review {{ $decks['due_today'] }} due cards</button>
        @endif

        <div class="card overflow-hidden">
            @forelse ($decks['data'] as $d)
                <button type="button" wire:click="start({{ $d['id'] }})" class="w-full text-left flex items-center gap-3 px-5 min-h-[64px] border-t border-divider first:border-t-0 hover:bg-page">
                    <span class="w-10 h-10 rounded-xl bg-chip flex items-center justify-center shrink-0"><x-icon name="cards" size="18"/></span>
                    <span class="flex-1 min-w-0">
                        <span class="block font-semibold truncate">{{ $d['title'] }}</span>
                        <span class="text-xs text-muted">{{ $d['cards'] }} cards · {{ $d['path'] }}</span>
                    </span>
                    <span class="text-[11px] font-semibold rounded-full px-2.5 py-1 {{ $d['due'] ? 'bg-wrong-bg text-wrong' : 'bg-teal-soft text-teal' }}">
                        {{ $d['due'] ? $d['due'].' due' : ($d['new'] ? $d['new'].' new' : 'Done today') }}
                    </span>
                </button>
            @empty
                <p class="p-6 text-sm text-muted text-center">No flashcard decks yet. New decks are added often.</p>
            @endforelse
        </div>
    @else
        <div class="flex items-center justify-between gap-3">
            <button type="button" class="text-sm text-teal" wire:click="backToDecks">← Decks</button>
            @if ($cards)<span class="mono text-sm text-muted">{{ min($i + 1, count($cards)) }} / {{ count($cards) }}</span>@endif
        </div>

        @if (! $card)
            <section class="card card-pad flex flex-col items-center text-center gap-3 py-10">
                <span class="w-14 h-14 rounded-2xl bg-teal-soft text-teal flex items-center justify-center"><x-icon name="check" size="24"/></span>
                <h2 class="font-display text-xl font-semibold">{{ $cards ? 'All done for now' : 'Nothing to review' }}</h2>
                <p class="text-sm text-muted max-w-sm">{{ $cards ? 'You reviewed '.$reviewed.' cards. They come back when it’s time to remember them.' : 'New cards appear as decks are added. Check back later.' }}</p>
                <div class="flex gap-2 mt-2">
                    <button type="button" class="btn btn-light" wire:click="start({{ $deck ?? 0 }})">Load more cards</button>
                    <button type="button" class="btn btn-primary" wire:click="backToDecks">Back to decks</button>
                </div>
            </section>
        @else
            <div class="flex gap-1" aria-hidden="true">
                @foreach (array_slice($cards, 0, 30) as $k => $c)
                    <span class="flex-1 h-1.5 rounded-full {{ $k < $i ? 'bg-teal' : ($k === $i ? 'bg-navy' : 'bg-chip') }}"></span>
                @endforeach
            </div>

            {{-- Flip card: click or press Space to see the answer, then rate it. --}}
            <div x-data="{ back: false }" wire:key="card-{{ $card['id'] }}" @keydown.space.window.prevent="back = !back" class="flex flex-col gap-4">
                <button type="button" @click="back = !back" class="relative h-80 [perspective:1200px] text-left" :aria-label="back ? 'Show question' : 'Show answer'">
                    <span class="absolute inset-0 rounded-[28px] p-6 flex flex-col gap-3 bg-white border border-line shadow-md transition-transform duration-500 [backface-visibility:hidden]" :style="back ? 'transform: rotateY(180deg)' : ''">
                        <span class="flex justify-between text-[11px] font-semibold uppercase tracking-[0.08em] text-muted"><span>Question</span><span>{{ $card['path'] }}</span></span>
                        <span class="flex-1 flex flex-col justify-center gap-3 overflow-auto">
                            <span class="font-display text-2xl font-semibold leading-snug text-navy">{{ $card['front'] }}</span>
                            @if ($card['prompt'])<span class="text-slate">{{ $card['prompt'] }}</span>@endif
                        </span>
                        <span class="text-xs text-muted flex items-center gap-1.5"><x-icon name="refresh" size="14"/>Click the card to flip</span>
                    </span>
                    <span class="absolute inset-0 rounded-[28px] p-6 flex flex-col gap-3 bg-navy text-white shadow-md transition-transform duration-500 [backface-visibility:hidden]" :style="back ? '' : 'transform: rotateY(-180deg)'">
                        <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-haze">Answer</span>
                        <span class="flex-1 flex flex-col justify-center gap-3 overflow-auto">
                            <span class="font-display text-2xl font-semibold leading-snug">{{ $card['back'] }}</span>
                            @if ($card['detail'])<span class="text-haze-3 text-sm leading-relaxed">{{ $card['detail'] }}</span>@endif
                        </span>
                        <span class="text-xs text-haze">How well did you know it?</span>
                    </span>
                </button>

                <div class="grid grid-cols-4 gap-2">
                    @foreach ($card['buttons'] as $b)
                        @php
                            $label = [1 => 'Again', 2 => 'Hard', 3 => 'Good', 4 => 'Easy'][$b['rating']];
                            $tone = $b['rating'] === 1 ? 'bg-wrong-bg text-wrong border-wrong-bg' : ($b['rating'] === 4 ? 'bg-teal-soft text-teal border-teal-soft' : 'bg-white text-navy border-line');
                        @endphp
                        <button type="button" wire:click="rate({{ $b['rating'] }})" :disabled="!back" class="h-14 rounded-2xl border flex flex-col items-center justify-center gap-0.5 disabled:opacity-40 {{ $tone }}">
                            <span class="text-sm font-semibold">{{ $label }}</span>
                            <span class="mono text-[11px]">{{ $b['interval'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
</div>
