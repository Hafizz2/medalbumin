@php
    $cats = [
        ['resident', 'Residents & specialists', 'Departments from Internal Medicine to Radiology, with notes and questions for each.', 'bg-navy text-white', 'text-haze', 'images/hub-resident.jpg', '#062A5E'],
        ['medical', 'Medical students', 'Exams and topics, past questions 2018–2025 and organised notes.', 'bg-teal text-white', 'text-teal-soft', 'images/hub-medical.jpg', '#017F8E'],
        ['highschool', 'High school students', 'Grade 9–12 notes and exam questions, by subject.', 'bg-sand-bg text-navy', 'text-sand', 'images/hub-highschool.jpg', '#FFF3D6'],
    ];
@endphp
<div class="flex flex-col gap-5">
    <div>
        <h1 class="font-display text-3xl font-semibold">What are you studying for{{ auth()->user()->name ? ', '.\Illuminate\Support\Str::before(auth()->user()->name, ' ') : '' }}?</h1>
        <p class="text-sm text-muted mt-1">Pick your category. You can switch anytime.</p>
    </div>
    <div class="grid gap-4 md:grid-cols-3">
        @foreach ($cats as [$key, $title, $sub, $tone, $soft, $art, $hex])
            <button type="button" wire:click="pick('{{ $key }}')" class="relative text-left rounded-[26px] overflow-hidden {{ $tone }} shadow-md hover:scale-[1.01] transition min-h-40 md:min-h-80 flex md:flex-col-reverse {{ $current === $key ? 'ring-4 ring-accent' : '' }}">
                <span class="relative z-10 w-[62%] md:w-full p-5 flex flex-col gap-2 justify-center">
                    <span class="font-display text-xl font-semibold">{{ $title }}</span>
                    <span class="text-sm {{ $soft }}">{{ $sub }}</span>
                    <span class="text-sm font-semibold mt-1">{{ $current === $key ? 'Continue' : 'Open' }} →</span>
                </span>
                {{-- Photo on the right (on top on wide screens), fading into the card colour so the text stays readable. --}}
                <span class="absolute inset-y-0 right-0 w-1/2 md:relative md:w-full md:h-44 md:shrink-0" aria-hidden="true">
                    <img src="{{ asset($art) }}" alt="" class="w-full h-full object-cover object-top">
                    <span class="absolute inset-0 md:hidden" style="background: linear-gradient(90deg, {{ $hex }} 0%, {{ $hex }}99 40%, {{ $hex }}00 100%)"></span>
                    <span class="absolute inset-x-0 bottom-0 h-16 hidden md:block" style="background: linear-gradient(0deg, {{ $hex }} 0%, {{ $hex }}00 100%)"></span>
                </span>
            </button>
        @endforeach
    </div>
</div>
