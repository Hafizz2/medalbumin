<div class="flex flex-col gap-5">
    <div class="flex items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-3xl font-semibold">Study</h1>
            <p class="text-sm text-muted mt-1">{{ count($departments) }} {{ $audience === 'highschool' ? 'subjects' : 'departments' }} · {{ number_format($total) }} questions</p>
        </div>
        @if ($audience === 'medical')<a href="{{ route('webapp.papers') }}" wire:navigate class="btn btn-light btn-sm no-underline">Past papers</a>@endif
    </div>
    @include('livewire.web._dept-grid', [
        'items' => collect($departments)->map(fn ($d) => $d['grade'] ? array_merge($d, ['name' => 'Grade '.$d['grade'].' · '.$d['name']]) : $d)->all(),
        'href' => fn ($d) => route('webapp.department', $d['id']),
    ])
</div>
