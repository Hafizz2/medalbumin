{{-- A department: two choices only, each going straight into questions from the whole department. --}}
<div class="flex flex-col gap-5">
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('webapp.home') }}" class="text-sm text-teal no-underline">← Back</a>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-3xl font-semibold">{{ $d['name'] }}</h1>
            <p class="text-sm text-muted mt-1">{{ number_format($d['questions']) }} questions · {{ $d['done_pct'] }}% done · {{ $d['accuracy'] !== null ? $d['accuracy'].'% accuracy' : 'no answers yet' }}</p>
        </div>
        <a href="{{ route('webapp.notes', ['department' => $d['id']]) }}" wire:navigate class="btn btn-light btn-sm no-underline">Notes</a>
    </div>
    @if ($error)<div class="rounded-2xl bg-warn-bg text-warn text-sm p-3">{{ $error }}</div>@endif

    <h2 class="font-display text-xl font-semibold">How do you want to study?</h2>
    <div class="grid gap-4 md:grid-cols-2">
        <button type="button" wire:click="startMode('practice')" wire:loading.attr="disabled" @disabled(! $d['questions'])
                class="text-left rounded-3xl bg-teal-soft text-teal p-6 flex flex-col gap-3 hover:scale-[1.01] transition disabled:opacity-50">
            <span class="flex items-center gap-3">
                <span class="w-12 h-12 rounded-2xl bg-white flex items-center justify-center"><x-icon name="check" size="24"/></span>
                <span class="flex-1 font-display text-2xl font-semibold">Study mode</span>
                <x-icon name="arrow-right" size="20"/>
            </span>
            <span class="text-sm">{{ min($d['questions'], 20) }} questions. See the right answer and the explanation after each one. No timer.</span>
        </button>
        <button type="button" wire:click="startMode('timed')" wire:loading.attr="disabled" @disabled(! $d['questions'])
                class="text-left rounded-3xl bg-navy text-page p-6 flex flex-col gap-3 hover:scale-[1.01] transition disabled:opacity-50">
            <span class="flex items-center gap-3">
                <span class="w-12 h-12 rounded-2xl bg-navy-2 flex items-center justify-center"><x-icon name="timer" size="24"/></span>
                <span class="flex-1 font-display text-2xl font-semibold">Exam mode</span>
                <x-icon name="arrow-right" size="20"/>
            </span>
            <span class="text-sm text-haze">{{ min($d['questions'], 50) }} questions with a timer, like the real exam. Your score and the answers come at the end.</span>
        </button>
    </div>
</div>
