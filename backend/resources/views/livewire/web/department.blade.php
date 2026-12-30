<div class="flex flex-col gap-5" x-data="{ open: null }">
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('webapp.home') }}" class="text-sm text-teal no-underline">← Back</a>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-3xl font-semibold">{{ $d['name'] }}</h1>
            <p class="text-sm text-muted mt-1">{{ number_format($d['questions']) }} questions · {{ $d['done_pct'] }}% done · {{ $d['accuracy'] !== null ? $d['accuracy'].'% accuracy' : 'no answers yet' }}</p>
        </div>
        <span class="flex gap-2">
            <a href="{{ route('webapp.notes', ['department' => $d['id']]) }}" wire:navigate class="btn btn-light btn-sm no-underline">Notes</a>
            @if ($d['questions'])<button type="button" class="btn btn-primary btn-sm" wire:click="practiseAll(@js($d['name']), {{ (int) $d['questions'] }})">Practise 20 questions</button>@endif
        </span>
    </div>
    @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-3">{{ $error }}</div>@endif

    <div class="card overflow-hidden">
        @forelse ($d['subcategories'] as $s)
            <div class="border-t border-divider first:border-t-0" wire:key="sub-{{ $s['id'] }}">
                <button type="button" class="w-full flex items-center gap-3 px-5 min-h-[64px] text-left" @click="open = open === {{ $s['id'] }} ? null : {{ $s['id'] }}">
                    <span class="flex-1">
                        <span class="block font-semibold">{{ $s['name'] }}</span>
                        <span class="text-xs text-muted">{{ $s['questions'] }} questions{{ $s['notes'] ? ' · '.$s['notes'].' notes' : '' }}{{ $s['accuracy'] !== null ? ' · '.$s['accuracy'].'%' : '' }}</span>
                    </span>
                    <x-icon name="chevron-down"/>
                </button>
                <div x-show="open === {{ $s['id'] }}" x-cloak class="px-5 pb-4 flex flex-col gap-2">
                    <div class="flex flex-wrap gap-2">
                        @if ($s['questions'])<button type="button" class="btn btn-primary btn-sm" wire:click="practise({{ $s['id'] }}, null, @js($s['name']), {{ (int) $s['questions'] }})">Practise all</button>@endif
                        @if ($s['notes'])<a href="{{ route('webapp.notes', ['subcategory' => $s['id']]) }}" wire:navigate class="btn btn-light btn-sm no-underline">Notes</a>@endif
                    </div>
                    @foreach ($s['topics'] as $tp)
                        <button type="button" class="text-left text-sm rounded-xl bg-page px-3 py-2 hover:bg-chip" wire:click="practise({{ $s['id'] }}, {{ $tp['id'] }}, @js($tp['name']))">{{ $tp['name'] }}</button>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="p-6 text-sm text-muted text-center">No topics yet.</p>
        @endforelse
    </div>
    @include('livewire.web._mode-picker')
</div>
