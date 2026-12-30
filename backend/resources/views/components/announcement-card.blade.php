@props(['title', 'body' => null, 'action' => null, 'image' => null, 'tone' => 'navy', 'href' => null, 'preview' => false])
{{-- One Home announcement, same design as the phone (components/home/AnnouncementCarousel.tsx):
     a 2:1 image filling the card, with a one-line title on a see-through band. The text and button
     label aren't drawn; screen readers get them through aria-label. --}}
@php
    [$bg, $line] = [
        'navy' => ['#0D3672', '#1F5196'],
        'teal' => ['#C8ECEF', '#A6DDE1'],
        'sand' => ['#F7E6BC', '#EDD69C'],
        'sky' => ['#D9E8F7', '#BCD4EE'],
    ][$tone] ?? ['#0D3672', '#1F5196'];
    $tag = $href ? 'a' : 'div';
    $arrow = $href || $preview;
    $label = implode('. ', array_filter([$title, $body, $arrow ? $action : null]));
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif aria-label="{{ $label }}"
    {{ $attributes->merge(['class' => 'group relative block overflow-hidden rounded-[20px] border aspect-[2/1] no-underline']) }}
    style="background: {{ $bg }}; border-color: rgba(6,42,94,.10)">
    @if ($image)
        <img src="{{ $image }}" alt="" class="absolute inset-0 w-full h-full object-cover transition-transform duration-300 group-hover:scale-[1.02]" loading="lazy">
    @else
        <svg aria-hidden="true" class="absolute inset-0 w-full h-full pointer-events-none" viewBox="0 0 400 200" preserveAspectRatio="none">
            <path d="M0 84 H248 l10 -16 l12 34 l14 -52 l14 46 l10 -12 H400" fill="none" stroke="{{ $line }}" stroke-width="2.5" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
        </svg>
    @endif
    <span class="absolute left-2.5 right-2.5 bottom-2.5 min-h-[42px] flex items-center gap-2.5 pl-3.5 {{ $arrow ? 'pr-1.5' : 'pr-3.5' }} rounded-[14px] border border-white/15 text-white"
        style="background: rgba(4,20,44,.58)">
        <span class="flex-1 min-w-0 truncate text-[15px] font-semibold">{{ $title }}</span>
        @if ($arrow)
            <span class="w-[30px] h-[30px] shrink-0 rounded-full grid place-items-center bg-white/20"><x-icon name="arrow-right" size="15"/></span>
        @endif
    </span>
</{{ $tag }}>
