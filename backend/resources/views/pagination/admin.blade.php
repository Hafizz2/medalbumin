{{-- Compact pager for admin lists: "1–20 of 211" and page buttons, wraps cleanly in narrow columns. --}}
@if ($paginator->hasPages())
    @php
        $page = $paginator->currentPage();
        $last = $paginator->lastPage();
        $name = $paginator->getPageName();
        $window = collect(range(max(1, $page - 2), min($last, $page + 2)));
    @endphp
    <nav role="navigation" aria-label="Pages" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <span class="text-xs text-muted">{{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}</span>
        <span class="flex items-center gap-1">
            <button type="button" class="pager-btn" wire:click="previousPage('{{ $name }}')" @disabled($paginator->onFirstPage()) aria-label="Previous page"><x-icon name="chevron-right" size="14" class="rotate-180"/></button>
            @if ($window->first() > 1)
                <button type="button" class="pager-btn" wire:click="gotoPage(1, '{{ $name }}')">1</button>
                @if ($window->first() > 2)<span class="px-1 text-muted text-xs">…</span>@endif
            @endif
            @foreach ($window as $n)
                <button type="button" class="pager-btn {{ $n === $page ? 'pager-on' : '' }}" wire:click="gotoPage({{ $n }}, '{{ $name }}')" @if ($n === $page) aria-current="page" @endif>{{ $n }}</button>
            @endforeach
            @if ($window->last() < $last)
                @if ($window->last() < $last - 1)<span class="px-1 text-muted text-xs">…</span>@endif
                <button type="button" class="pager-btn" wire:click="gotoPage({{ $last }}, '{{ $name }}')">{{ $last }}</button>
            @endif
            <button type="button" class="pager-btn" wire:click="nextPage('{{ $name }}')" @disabled(! $paginator->hasMorePages()) aria-label="Next page"><x-icon name="chevron-right" size="14"/></button>
        </span>
    </nav>
@endif
