@props(['size' => 'md', 'dark' => false, 'href' => null])
{{-- The MedAlbumin logo: the mark in its tile, then the name. Use it wherever the name appears. --}}
@php
    [$tile, $img, $text] = match ($size) {
        'sm' => ['w-8 h-8 rounded-[10px]', 'w-6 h-7', 'text-lg'],
        'lg' => ['w-12 h-12 rounded-[14px]', 'w-9 h-10', 'text-2xl'],
        default => ['w-10 h-10 rounded-xl', 'w-7 h-8', 'text-xl'],
    };
    $tag = $href ? 'a' : 'span';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5 no-underline']) }} aria-label="MedAlbumin">
    <span class="{{ $tile }} {{ $dark ? 'bg-white' : 'bg-white border border-line' }} flex items-center justify-center shrink-0 shadow-sm"><img src="{{ asset('images/medalbumin-mark.png') }}" alt="" class="{{ $img }} object-contain"></span>
    <span class="font-display {{ $text }} font-bold tracking-[-0.01em]" aria-hidden="true"><span class="{{ $dark ? 'text-white' : 'text-navy' }}">Med</span><span class="{{ $dark ? 'text-accent' : 'text-teal' }}">Albumin</span></span>
</{{ $tag }}>
