{{-- "How do you want to take it?" — Practice or Mock exam. Used with App\Livewire\Web\Concerns\StartsQuiz. --}}
@if ($pendingQuiz)
    <div class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-navy/50 p-0 md:p-6" role="dialog" aria-modal="true" aria-labelledby="mode-title"
         x-data x-on:keydown.escape.window="$wire.cancelQuiz()">
        <div class="absolute inset-0" wire:click="cancelQuiz"></div>
        <div class="relative w-full md:max-w-lg bg-white rounded-t-[28px] md:rounded-[28px] p-5 md:p-6 flex flex-col gap-4 shadow-xl">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-xs text-muted">{{ $pendingQuiz['title'] }}</p>
                    <h2 id="mode-title" class="font-display text-2xl font-semibold">How do you want to take it?</h2>
                </div>
                <button type="button" class="w-9 h-9 rounded-full bg-chip flex items-center justify-center" wire:click="cancelQuiz" aria-label="Close"><x-icon name="x" size="18"/></button>
            </div>

            <button type="button" wire:click="startQuiz('practice')" wire:loading.attr="disabled" class="group text-left rounded-2xl border-2 border-line hover:border-teal p-4 flex gap-4 items-start transition-colors">
                <span class="w-12 h-12 shrink-0 rounded-2xl bg-teal-soft text-teal flex items-center justify-center"><x-icon name="check" size="22"/></span>
                <span class="flex-1">
                    <span class="flex items-center gap-2"><span class="font-display text-lg font-semibold">Practice</span><span class="text-[11px] rounded-full bg-teal-soft text-teal px-2 py-0.5 font-semibold">Learn as you go</span></span>
                    <span class="block text-sm text-slate mt-0.5">See right or wrong after each answer, with the explanation. No timer.</span>
                </span>
            </button>

            <button type="button" wire:click="startQuiz('timed')" wire:loading.attr="disabled" class="group text-left rounded-2xl border-2 border-line hover:border-navy p-4 flex gap-4 items-start transition-colors">
                <span class="w-12 h-12 shrink-0 rounded-2xl bg-navy text-white flex items-center justify-center"><x-icon name="timer" size="22"/></span>
                <span class="flex-1">
                    <span class="flex items-center gap-2"><span class="font-display text-lg font-semibold">Mock exam</span><span class="text-[11px] rounded-full bg-chip text-navy px-2 py-0.5 font-semibold">Like the real exam</span></span>
                    <span class="block text-sm text-slate mt-0.5">{{ $pendingQuiz['count'] }} questions in {{ $pendingQuiz['minutes'] }} minutes. Flag questions, change answers, and see your score and the answers when you submit.</span>
                </span>
            </button>
            <p class="text-xs text-muted text-center" wire:loading wire:target="startQuiz">Getting your questions ready…</p>
        </div>
    </div>
@endif
