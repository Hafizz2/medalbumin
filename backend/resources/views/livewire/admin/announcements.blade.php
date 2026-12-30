<div class="flex flex-col gap-[22px]">
    <header class="flex flex-col gap-1">
        <span class="eyebrow">A swipeable row of cards at the top of Home · in the app and the web app</span>
        <h1 class="h-title">Home announcements</h1>
    </header>

    <div class="px-3.5 py-2.5 rounded-2xl bg-sand-bg text-sm text-sand">
        News and study updates only: a new paper, an exam date, a schedule change. The app stores reject apps that show prices, discounts, “upgrade” or buy buttons, so cards can’t contain that wording and can’t open a payment page.
    </div>

    <div class="grid gap-3.5 grid-cols-1 xl:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] items-start">
        <form wire:submit="save" class="card card-pad flex flex-col gap-3.5">
            <h2 class="h-section">{{ $editingId ? 'Edit card' : 'New card' }}</h2>
            <x-lang-field model="title" label="Title" :live="true" :values="$title" placeholder="Past exam papers, explained"/>
            <x-lang-field model="body" label="Text (optional · not drawn on the card, read out by screen readers)" :live="true" :values="$body" textarea placeholder="Real national papers with an explanation for every answer."/>
            <x-lang-field model="actionLabel" label="Button text (optional · read out by screen readers)" :live="true" :values="$actionLabel" placeholder="Open papers"/>
            <label class="label">Image (recommended · wide 2:1, about 1200×600, under 2 MB · fills the whole card; keep the bottom third plain, the title sits there)
                <input type="file" accept="image/png,image/jpeg,image/webp" class="field" wire:model="image">
                @error('image')<span class="error">{{ $message }}</span>@enderror
            </label>
            @if ($image && method_exists($image, 'temporaryUrl'))
                <img src="{{ $image->temporaryUrl() }}" alt="" class="rounded-2xl max-h-40 object-cover">
            @elseif ($editing?->image_path && ! $removeImage)
                <div class="flex items-center gap-3">
                    <img src="{{ $editing->imageUrl() }}" alt="" class="rounded-2xl max-h-28 object-cover">
                    <button type="button" class="text-xs font-semibold text-stop" wire:click="$set('removeImage', true)">Remove image</button>
                </div>
            @endif
            <div class="grid grid-cols-2 gap-3">
                <label class="label">Shown to
                    <select class="field" wire:model="audience">
                        <option value="">Everyone</option>
                        @foreach ($audiences as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="label">When tapped, open
                    <select class="field" wire:model="link">
                        @foreach ($links as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="label">Colour
                    <select class="field" wire:model.live="tone">
                        @foreach ($tones as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="label">Order (lower shows first)
                    <input type="number" min="0" max="999" class="field" wire:model="sort">
                </label>
                <label class="label">Show from (optional)
                    <input type="datetime-local" class="field" wire:model="startsAt">
                </label>
                <label class="label">Hide after (optional)
                    <input type="datetime-local" class="field" wire:model="endsAt">
                    @error('endsAt')<span class="error">{{ $message }}</span>@enderror
                </label>
            </div>
            <div class="flex flex-col gap-1.5">
                <span class="text-[13px] font-semibold text-slate">Preview <span class="font-normal text-muted">· updates when you change a field</span></span>
                <x-announcement-card :preview="true" :title="($title['en'] ?? '') ?: 'Your title'" :body="($body['en'] ?? '') ?: null" :action="($actionLabel['en'] ?? '') ?: null" :tone="$tone"
                    :image="$image && method_exists($image, 'temporaryUrl') ? $image->temporaryUrl() : ($editingId && ! $removeImage ? \App\Models\Announcement::query()->find($editingId)?->imageUrl() : null)" />
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="isActive"> Showing</label>
            <div class="flex justify-end gap-2">
                @if ($editingId)<button type="button" class="btn" wire:click="resetForm">Cancel</button>@endif
                <button class="btn btn-primary" wire:loading.attr="disabled">{{ $editingId ? 'Save' : 'Add card' }}</button>
            </div>
        </form>

        <section class="card overflow-hidden">
            <h2 class="h-section px-5 pt-4 pb-3">Cards</h2>
            @forelse ($cards as $a)
                <div class="px-5 py-4 border-t border-divider flex flex-wrap items-start gap-4 {{ $a->is_active ? '' : 'opacity-60' }}" wire:key="a-{{ $a->id }}">
                    <x-announcement-card class="w-full sm:w-[400px] shrink-0" :preview="true" :title="$a->getTranslation('title', 'en')" :body="$a->getTranslation('body', 'en') ?: null" :action="$a->getTranslation('action_label', 'en') ?: null" :image="$a->imageUrl()" :tone="$a->tone" />
                    <div class="min-w-0 flex-1">
                        <div class="text-xs text-muted mt-1">
                            {{ $a->audience ? $audiences[$a->audience] : 'Everyone' }} · {{ $links[$a->link ?? ''] ?? 'Nothing' }} · order {{ $a->sort }}
                            @if ($a->starts_at) · from {{ $a->starts_at->format('j M H:i') }}@endif
                            @if ($a->ends_at) · until {{ $a->ends_at->format('j M H:i') }}@endif
                        </div>
                    </div>
                    <div class="flex flex-col items-end gap-1.5 shrink-0">
                        <span class="badge {{ $a->is_active ? 'badge-ok' : 'badge-sky' }}">{{ $a->is_active ? 'Showing' : 'Hidden' }}</span>
                        <div class="flex gap-2 text-xs font-semibold">
                            <button type="button" class="text-teal" wire:click="edit({{ $a->id }})">Edit</button>
                            <button type="button" class="text-slate" wire:click="toggle({{ $a->id }})">{{ $a->is_active ? 'Hide' : 'Show' }}</button>
                            <button type="button" class="text-stop" wire:click="delete({{ $a->id }})" wire:confirm="Delete this card?">Delete</button>
                        </div>
                    </div>
                </div>
            @empty
                <p class="px-5 pb-6 text-sm text-muted">No cards yet. Home shows no carousel until you add one.</p>
            @endforelse
        </section>
    </div>
</div>
