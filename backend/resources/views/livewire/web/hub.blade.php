@php
    $cats = [
        ['resident', 'Residents & specialists', 'Departments from Internal Medicine to Radiology, with notes and questions for each.', 'bg-navy text-white', 'text-haze', 'images/hub-resident.jpg'],
        ['medical', 'Medical students', 'Exams and topics, past questions 2018–2025 and organised notes.', 'bg-teal text-white', 'text-teal-soft', 'images/hub-medical.jpg'],
        ['highschool', 'High school students', 'Grade 9–12 notes and exam questions, by subject.', 'bg-[#FFF0C3] text-navy', 'text-sand', 'images/hub-highschool.jpg'],
    ];
@endphp
<div class="flex flex-col gap-5">
    <div>
        <h1 class="font-display text-3xl font-semibold">What are you studying for{{ auth()->user()->name ? ', '.\Illuminate\Support\Str::before(auth()->user()->name, ' ') : '' }}?</h1>
        <p class="text-sm text-muted mt-1">Pick your category. You can switch anytime.</p>
    </div>
    <div class="grid gap-4 md:grid-cols-3">
        @foreach ($cats as [$key, $title, $sub, $tone, $soft, $art])
            <button type="button" wire:click="pick('{{ $key }}')" class="relative text-left rounded-[26px] overflow-hidden {{ $tone }} shadow-md hover:scale-[1.01] transition flex min-h-[168px] md:min-h-[190px] {{ $current === $key ? 'ring-4 ring-accent' : '' }}">
                <img src="{{ asset($art) }}" alt="" class="absolute inset-y-0 right-0 h-full w-[46%] object-cover object-right-bottom">
                <span class="relative flex-1 p-5 flex flex-col gap-2 mr-[44%]">
                    <span class="font-display text-xl font-semibold">{{ $title }}</span>
                    <span class="text-sm {{ $soft }}">{{ $sub }}</span>
                    <span class="text-sm font-semibold mt-1">{{ $current === $key ? 'Continue' : 'Open' }} →</span>
                </span>
            </button>
        @endforeach
    </div>
</div>
