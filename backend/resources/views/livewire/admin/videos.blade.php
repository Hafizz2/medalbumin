<div class="flex flex-col gap-[22px]">
    <header class="flex flex-wrap items-center justify-between gap-3.5">
        <div class="flex flex-col gap-1">
            <span class="eyebrow">{{ number_format($total) }} lessons · {{ $hours }} hours</span>
            <h1 class="h-title">Videos</h1>
        </div>
        <button type="button" class="btn btn-primary" wire:click="newVideo"><x-icon name="plus" size="16" stroke="2.4"/>Add video</button>
    </header>

    <div class="flex flex-wrap items-center gap-2.5">
        <div class="seg" role="tablist" aria-label="Category">
            @foreach (['resident' => 'Residents', 'medical' => 'Medical students', 'highschool' => 'High school'] as $k => $label)
                <button type="button" role="tab" class="seg-btn" aria-selected="{{ $audience === $k ? 'true' : 'false' }}" wire:click="$set('audience', '{{ $k }}')">{{ $label }} <span class="mono text-[11px] text-muted ml-1">{{ $audienceCounts[$k] ?? 0 }}</span></button>
            @endforeach
        </div>
        <select wire:model.live="department" class="field !h-10 !w-auto">
            <option value="">{{ $audience === 'highschool' ? 'All subjects' : 'All departments' }}</option>
            @foreach ($filterDepartments as $d)<option value="{{ $d->id }}">{{ $d->grade ? 'Grade '.$d->grade.' · ' : '' }}{{ $d->name }}</option>@endforeach
        </select>
        <label class="h-10 w-full sm:w-[240px] sm:ml-auto rounded-xl bg-white border border-line flex items-center gap-2 px-3">
            <x-icon name="search" size="15" class="text-muted"/>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search titles" class="flex-1 border-0 outline-0 bg-transparent text-sm">
        </label>
    </div>

    <section class="card overflow-hidden">
        @forelse ($videos as $v)
            <button type="button" wire:key="v-{{ $v->id }}" wire:click="edit({{ $v->id }})" class="w-full text-left px-5 py-3 flex items-center gap-4 border-b border-divider cursor-pointer {{ $selected === $v->id ? 'row-sel' : 'bg-white hover:bg-page' }}">
                @if ($v->thumbnailUrl())<img src="{{ $v->thumbnailUrl() }}" alt="" class="w-16 h-10 rounded-lg object-cover shrink-0">@else<span class="w-16 h-10 rounded-lg bg-navy text-accent flex items-center justify-center shrink-0"><x-icon name="play" size="14"/></span>@endif
                <span class="flex flex-col min-w-0 flex-1">
                    <span class="font-semibold truncate">{{ $v->title }}</span>
                    <span class="text-xs text-muted truncate">{{ $v->breadcrumb() }} · {{ $v->durationLabel() }} · {{ number_format($v->views_count) }} views</span>
                </span>
                @if ($v->status !== 'published')
                    <span class="badge {{ $v->status === 'failed' ? 'badge-stop' : 'badge-muted' }}">{{ ucfirst($v->status) }}</span>
                @else
                    <span class="badge {{ $v->access === 'free' ? 'badge-ok' : 'badge-navy' }}">{{ $v->access === 'free' ? 'Free' : 'Full access' }}</span>
                @endif
            </button>
        @empty
            <div class="p-10 text-center text-sm text-muted">No videos here yet.<br><button type="button" class="btn btn-light btn-sm mt-3" wire:click="newVideo">Add the first one</button></div>
        @endforelse
        <div class="px-4 py-3">{{ $videos->links('pagination.admin', ['scrollTo' => false]) }}</div>
    </section>

    @if ($editing)
        <div class="fixed inset-0 z-40 bg-navy/40" wire:click="$set('editing', false)" aria-hidden="true"></div>
        <section class="fixed inset-y-0 right-0 z-50 w-full max-w-[640px] bg-white shadow-2xl p-6 flex flex-col gap-4 overflow-y-auto" role="dialog" aria-modal="true" aria-label="Video" wire:keydown.escape.window="$set('editing', false)">
            <div class="flex items-center gap-3">
                <button type="button" class="btn btn-light btn-sm" wire:click="$set('editing', false)" aria-label="Close"><x-icon name="x" size="16"/></button>
                <h2 class="h-section">{{ $selected ? 'Edit video' : 'Add video' }}</h2>
            </div>

            <div class="seg w-fit">
                @foreach (['upload' => 'Upload file', 'youtube' => 'YouTube', 'url' => 'Video link'] as $k => $label)
                    <button type="button" class="seg-btn" aria-pressed="{{ $form['source'] === $k ? 'true' : 'false' }}" wire:click="$set('form.source', '{{ $k }}')">{{ $label }}</button>
                @endforeach
            </div>
            @if ($form['source'] === 'upload')
                <div x-data="{ progress: 0, uploading: false }" x-on:livewire-upload-start="uploading = true" x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-progress="progress = $event.detail.progress" class="flex flex-col gap-2">
                    <label class="rounded-2xl border-2 border-dashed border-line hover:border-teal bg-page px-4 py-6 flex flex-col items-center gap-1 text-center cursor-pointer">
                        <x-icon name="upload" size="22" class="text-teal"/>
                        <span class="text-sm font-semibold">{{ $file ? $file->getClientOriginalName() : 'Choose a video file' }}</span>
                        <span class="text-xs text-muted">MP4 or MOV. We compress it to 720p and 360p for slow connections.</span>
                        <input type="file" accept="video/*" class="sr-only" wire:model="file">
                    </label>
                    <div x-show="uploading" class="flex flex-col gap-1"><span class="bar"><span :style="`width:${progress}%`"></span></span><span class="text-xs text-muted" x-text="progress + '%'"></span></div>
                    @if ($current?->status === 'processing')<span class="text-xs text-muted">Compressing… refresh in a few minutes.</span>@endif
                    @error('file')<span class="error">{{ $message }}</span>@enderror
                </div>
            @else
                <div class="grid sm:grid-cols-[1fr_140px] gap-3">
                    <label class="label">{{ $form['source'] === 'youtube' ? 'YouTube link (unlisted works)' : 'Link to an .mp4 / .m3u8' }}<input class="field" wire:model="form.url" placeholder="https://">@error('form.url')<span class="error">{{ $message }}</span>@enderror</label>
                    <label class="label">Length (mm:ss)<input class="field" wire:model="form.duration" placeholder="14:20">@error('form.duration')<span class="error">{{ $message }}</span>@enderror</label>
                </div>
            @endif

            <x-lang-field model="form.title" label="Title" :values="$form['title'] ?? []"/>
            <div class="grid sm:grid-cols-2 gap-3">
                <label class="label">Department / subject
                    <select class="field" wire:model.live="form.department_id">
                        @foreach ($departments->groupBy('audience') as $aud => $group)<optgroup label="{{ \App\Support\Audience::ALL[$aud] ?? $aud }}">@foreach ($group as $d)<option value="{{ $d->id }}">{{ $d->grade ? 'Grade '.$d->grade.' · ' : '' }}{{ $d->name }}</option>@endforeach</optgroup>@endforeach
                    </select>
                </label>
                <label class="label">Subcategory<select class="field" wire:model.live="form.subcategory_id"><option value="">—</option>@foreach ($subcategories as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
                <label class="label">Topic<select class="field" wire:model="form.topic_id"><option value="">—</option>@foreach ($topics as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
                <label class="label">Who can watch<select class="field" wire:model="form.access"><option value="premium">Full access only</option><option value="free">Everyone (free)</option></select></label>
            </div>

            <details class="rounded-2xl border border-line px-4 py-3 group" @if ($errors->hasAny(['thumbnail', 'form.chapters', 'form.questions'])) open @endif>
                <summary class="text-sm font-semibold cursor-pointer list-none flex items-center justify-between">More options <span class="text-xs font-normal text-muted">lecturer, thumbnail, description, chapters, captions, linked questions</span></summary>
                <div class="flex flex-col gap-3.5 pt-4">
                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="label">Lecturer<input class="field" wire:model="form.lecturer"></label>
                        <label class="label">Thumbnail<input type="file" accept="image/*" class="field !h-auto py-2" wire:model="thumbnail"></label>
                    </div>
                    <x-lang-field model="form.description" label="Description" :values="$form['description'] ?? []" textarea/>
                    <label class="label">Chapters, one per line, “mm:ss Title”<textarea rows="3" class="field mono text-[13px]" wire:model="form.chapters" placeholder="00:00 Definition&#10;03:40 First-line treatment"></textarea></label>
                    <div class="grid sm:grid-cols-2 gap-3">
                        @foreach (\App\Models\Language::cached() as $l)
                            <label class="label">Captions {{ $l->native_name }} (.vtt) @if ($current?->captions[$l->code] ?? null)<span class="text-teal font-normal">✓ uploaded</span>@endif<input type="file" accept=".vtt" class="field !h-auto py-2" wire:model="captionFiles.{{ $l->code }}"></label>
                        @endforeach
                    </div>
                    <label class="label">Linked questions (codes)<input class="field mono text-[13px]" wire:model="form.questions" placeholder="Q-00012, Q-00013"></label>
                </div>
            </details>

            <div class="flex flex-wrap justify-end gap-2 pt-3 border-t border-divider mt-auto">
                @if ($selected)<button type="button" class="btn btn-danger mr-auto" wire:click="delete" wire:confirm="Delete this video and its files?">Delete</button>@endif
                <button type="button" class="btn btn-light" wire:click="save(false)" wire:loading.attr="disabled" wire:target="save,file">Save draft</button>
                <button type="button" class="btn btn-teal" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save,file">Publish</button>
            </div>
        </section>
    @endif
</div>
