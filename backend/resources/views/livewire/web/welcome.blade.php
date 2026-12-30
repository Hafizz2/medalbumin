{{-- Minimal first screen, like the phone app: one line about us, then try free questions, create an account, or log in. --}}
<div class="min-h-screen flex flex-col">
    <header class="px-5 md:px-10 pt-5 flex items-center justify-between">
        {{-- The logo goes to the public homepage, not back to this screen. --}}
        <x-brand :href="url('/')" />
        <a href="{{ route('webapp.login') }}" class="text-sm font-semibold text-navy no-underline">Log in</a>
    </header>

    <main class="flex-1 w-full max-w-md mx-auto px-5 py-10 flex flex-col justify-center gap-7">
        <div class="flex" aria-hidden="true">
            @foreach (['hub-resident', 'hub-medical', 'hub-highschool'] as $i => $img)
                <img src="{{ asset('images/'.$img.'.jpg') }}" alt="" class="w-14 h-14 rounded-full object-cover object-top ring-[3px] ring-page {{ $i ? '-ml-3.5' : '' }}">
            @endforeach
        </div>

        <div class="flex flex-col gap-3">
            <h1 class="font-display text-4xl leading-[1.08] tracking-tight text-navy">Study with focus.<br><span class="text-teal">Pass with confidence.</span></h1>
            <p class="text-slate">Questions, notes and past exams for residents, medical students and high school students in Ethiopia.</p>
        </div>

        <div class="flex flex-col gap-3">
            @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-3" role="alert">{{ $error }}</div>@endif
            <button type="button" wire:click="tryFree" wire:loading.attr="disabled" class="btn btn-primary h-13 text-base">
                <span wire:loading.remove wire:target="tryFree">Try {{ $free }} free questions →</span>
                <span wire:loading wire:target="tryFree">Opening…</span>
            </button>
            <a href="{{ route('webapp.login', ['mode' => 'signup']) }}" class="btn btn-light no-underline">Create a free account</a>
            <p class="text-sm text-slate text-center">I already have an account · <a href="{{ route('webapp.login') }}" class="font-semibold text-teal">Log in</a></p>
        </div>
    </main>

    <footer class="px-5 md:px-10 pb-6 text-xs text-muted flex flex-wrap gap-x-3 gap-y-1 justify-center">
        <span>For exam study, not medical advice.</span>
        <a href="{{ route('legal.privacy') }}">Privacy</a>
        <a href="{{ route('legal.terms') }}">Terms</a>
    </footer>
</div>
