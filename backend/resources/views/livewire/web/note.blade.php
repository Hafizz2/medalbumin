<div class="protect flex flex-col gap-5">
    <a href="{{ route('webapp.notes') }}" wire:navigate class="text-sm text-teal no-underline">← Notes</a>
    @if ($note)
        <div>
            <span class="text-xs text-muted">{{ $note['breadcrumb'] }} · {{ $note['read_minutes'] }} min read</span>
            <h1 class="font-display text-3xl font-semibold mt-1">{{ $note['title'] }}</h1>
        </div>
        <article class="card card-pad prose max-w-none leading-relaxed">{!! \App\Support\HtmlSanitizer::clean($note['body_html']) !!}</article>
        <div class="flex flex-wrap gap-3">
            @if (! empty($note['subcategory']['questions']))
                <button type="button" class="btn btn-primary" wire:click="practise({{ $note['subcategory']['id'] }}, @js($note['subcategory']['name']), {{ (int) $note['subcategory']['questions'] }})">
                    Practise {{ $note['subcategory']['name'] }} questions <span class="font-mono text-xs opacity-70">{{ $note['subcategory']['questions'] }} Q</span>
                </button>
            @endif
            @if ($note['attachment_url'])<a href="{{ $note['attachment_url'] }}" class="btn btn-light no-underline" target="_blank" rel="noopener">Open attachment</a>@endif
        </div>
        @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-4">{{ $error }}</div>@endif
    @else
        <div class="rounded-2xl bg-warn-bg text-warn text-sm p-4">{{ $loadError }}</div>
    @endif
    @include('livewire.web._mode-picker')
</div>
