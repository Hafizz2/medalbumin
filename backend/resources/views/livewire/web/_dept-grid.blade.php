{{-- $items: department summaries; $href: fn(array) => url --}}
@if (! count($items))
    <p class="text-sm text-muted text-center py-8">Nothing here yet. New material is added often.</p>
@else
    <div class="grid gap-3 grid-cols-2 lg:grid-cols-3">
        @foreach ($items as $d)
            <a href="{{ $href($d) }}" wire:navigate class="card p-4 flex flex-col gap-3 no-underline hover:border-teal min-h-[132px] justify-between">
                <span class="w-11 h-11 rounded-2xl flex items-center justify-center" style="background: {{ $d['color_bg'] }}; color: {{ $d['color_ink'] }}"><x-icon :name="$d['icon']" :size="22"/></span>
                <span class="flex flex-col gap-1.5">
                    <span class="font-semibold leading-tight">{{ $d['name'] }}</span>
                    <span class="text-xs text-muted">{{ $d['questions'] ? number_format($d['questions']).' questions' : 'Coming soon' }}</span>
                    @if ($d['questions'])<span class="h-1 rounded-full bg-chip overflow-hidden"><span class="block h-full bg-teal" style="width: {{ $d['done_pct'] }}%"></span></span>@endif
                </span>
            </a>
        @endforeach
    </div>
@endif
