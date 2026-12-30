<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-3xl font-semibold">Notes</h1>
            <p class="text-sm text-muted mt-1">Organised notes by subject.</p>
        </div>
        <input type="search" class="field max-w-xs" placeholder="Search notes" wire:model.live.debounce.400ms="q">
    </div>
    <div class="card overflow-hidden">
        @forelse ($notes as $n)
            <a href="{{ $n['locked'] ? '#' : route('webapp.note', $n['id']) }}" @unless ($n['locked']) wire:navigate @endunless class="flex items-center gap-3 px-5 min-h-[64px] border-t border-divider first:border-t-0 no-underline hover:bg-page">
                <span class="flex-1">
                    <span class="block font-semibold">{{ $n['title'] }} @if ($n['is_new'])<span class="ml-1 text-[11px] rounded-full bg-teal-soft text-teal px-2 py-0.5">New</span>@endif</span>
                    <span class="text-xs text-muted">{{ $n['breadcrumb'] }} · {{ $n['read_minutes'] }} min</span>
                </span>
                @if ($n['locked'])<x-icon name="lock"/>@else<x-icon name="chevron-right"/>@endif
            </a>
        @empty
            <p class="p-6 text-sm text-muted text-center">No notes yet.</p>
        @endforelse
    </div>
</div>
