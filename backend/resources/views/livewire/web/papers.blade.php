<div class="flex flex-col gap-5">
    <div>
        <h1 class="font-display text-3xl font-semibold">Past questions</h1>
        <p class="text-sm text-muted mt-1">Real exam papers by year, with explanations.</p>
    </div>
    <div class="flex rounded-2xl bg-chip p-1 max-w-md" role="tablist">
        @foreach (['exit' => 'Exit exam', 'qualification' => 'Qualification', 'block' => 'Block exams'] as $k => $label)
            <button type="button" role="tab" aria-selected="{{ $category === $k ? 'true' : 'false' }}" wire:click="$set('category', '{{ $k }}')" class="flex-1 h-10 rounded-xl text-sm {{ $category === $k ? 'bg-white font-semibold' : 'text-slate' }}">{{ $label }}</button>
        @endforeach
    </div>
    @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-3">{{ $error }}</div>@endif
    @php $papers = $grouped ? collect($rows)->flatMap(fn ($g) => $g['papers'])->all() : $rows; @endphp
    @forelse ($papers as $p)
        <button type="button" wire:click="open({{ $p['id'] }})" class="card p-4 flex items-center gap-4 text-left hover:border-teal" @disabled($p['locked'])>
            <span class="w-14 h-14 rounded-2xl bg-teal-soft text-teal flex flex-col items-center justify-center font-display font-bold">{{ $p['year'] ?? '—' }}</span>
            <span class="flex-1">
                <span class="block font-semibold">{{ $p['name'] }}{{ $p['ec_label'] ? ' · '.$p['ec_label'] : '' }}</span>
                <span class="text-xs text-muted">{{ $p['questions'] }} questions{{ $p['best_pct'] !== null ? ' · best '.$p['best_pct'].'%' : '' }}{{ $p['in_progress'] ? ' · in progress' : '' }}</span>
            </span>
            @if ($p['locked'])<x-icon name="lock"/>@else<x-icon name="chevron-right"/>@endif
        </button>
    @empty
        <p class="text-sm text-muted text-center py-8">No papers here yet.</p>
    @endforelse
    @include('livewire.web._mode-picker')
</div>
