<div class="flex flex-col gap-[22px]">
    <header class="flex flex-wrap items-center justify-between gap-3.5">
        <div class="flex flex-col gap-1">
            <span class="eyebrow">Content</span>
            <h1 class="h-title">Question bank</h1>
        </div>
        <div class="flex flex-wrap gap-2.5">
            @if ($reportedCount)
                <button type="button" class="btn btn-light" wire:click="$set('status', 'reported')"><x-icon name="flag" size="16"/>{{ $reportedCount }} reported</button>
            @endif
            <button type="button" class="btn btn-light" wire:click="$set('showImport', true)"><x-icon name="upload" size="16"/>Import</button>
            <button type="button" class="btn btn-primary" wire:click="newQuestion"><x-icon name="plus" size="16" stroke="2.4"/>New question</button>
        </div>
    </header>

    {{-- 1. Category --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="seg" role="tablist" aria-label="Category">
            @foreach (\App\Support\Audience::ALL as $k => $label)
                <button type="button" role="tab" class="seg-btn" aria-selected="{{ $audience === $k ? 'true' : 'false' }}" wire:click="$set('audience', '{{ $k }}')">
                    {{ ['resident' => 'Residents', 'medical' => 'Medical students', 'highschool' => 'High school'][$k] }}
                    <span class="mono text-[11px] text-muted ml-1">{{ number_format($audienceCounts[$k] ?? 0) }}</span>
                </button>
            @endforeach
        </div>
        <label class="h-10 w-full sm:w-[280px] rounded-xl bg-white border border-line flex items-center gap-2 px-3">
            <x-icon name="search" size="15" class="text-muted"/>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search code or text" class="flex-1 border-0 outline-0 bg-transparent text-sm">
        </label>
    </div>

    @if (! $questions)
        {{-- 2. Department or past paper --}}
        <div class="flex items-center justify-between gap-3">
            <div class="seg" role="tablist" aria-label="Browse by">
                <button type="button" role="tab" class="seg-btn" aria-selected="{{ $browse === 'departments' ? 'true' : 'false' }}" wire:click="$set('browse', 'departments')">{{ $audience === 'highschool' ? 'By subject' : 'By department' }}</button>
                <button type="button" role="tab" class="seg-btn" aria-selected="{{ $browse === 'papers' ? 'true' : 'false' }}" wire:click="$set('browse', 'papers')">By past paper</button>
            </div>
        </div>

        @if ($browse === 'departments')
            @forelse ($deptCards->groupBy(fn ($d) => $d->grade ? 'Grade '.$d->grade : '') as $heading => $cards)
                <section class="flex flex-col gap-3">
                    @if ($heading)<h2 class="text-sm font-semibold text-slate">{{ $heading }}</h2>@endif
                    <div class="grid gap-3 grid-cols-[repeat(auto-fill,minmax(230px,1fr))]">
                        @foreach ($cards as $d)
                            <button type="button" wire:key="dc-{{ $d->id }}" wire:click="$set('department', '{{ $d->id }}')" class="card px-4 py-4 flex items-center gap-3.5 text-left hover:border-teal cursor-pointer">
                                <span class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0" style="background: {{ $d->color_bg }}; color: {{ $d->color_ink }}"><x-icon :name="$d->icon ?: 'note'" size="20"/></span>
                                <span class="flex flex-col min-w-0 flex-1">
                                    <span class="font-semibold truncate">{{ $d->name }}</span>
                                    <span class="text-xs text-muted">{{ number_format($d->published_count) }} live @if ($d->pending_count)· <span class="text-amber-ink">{{ number_format($d->pending_count) }} draft</span>@endif</span>
                                </span>
                                @if (! $d->questions_count)<span class="badge badge-muted">Empty</span>@endif
                            </button>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="card card-pad text-center text-sm text-muted py-12">No departments in this category yet. Add them in Departments &amp; notes.</div>
            @endforelse
        @else
            <div class="card overflow-hidden">
                @forelse ($paperCards as $p)
                    <button type="button" wire:key="pc-{{ $p->id }}" wire:click="$set('paper', '{{ $p->id }}')" class="w-full text-left px-5 min-h-[60px] flex items-center gap-4 border-b border-divider hover:bg-page cursor-pointer">
                        <span class="mono text-sm font-semibold w-14 shrink-0">{{ $p->year ?? '—' }}</span>
                        <span class="flex flex-col flex-1 min-w-0"><span class="font-semibold truncate">{{ $p->name }}{{ $p->description ? ' · '.$p->description : '' }}</span><span class="text-xs text-muted">{{ \App\Models\Paper::CATEGORIES[$p->category] ?? $p->category }}</span></span>
                        <span class="text-sm text-muted">{{ number_format($p->questions_count) }} questions</span>
                        <span class="badge {{ $p->status === 'published' ? 'badge-ok' : 'badge-muted' }}">{{ $p->status === 'published' ? 'Live' : 'Draft' }}</span>
                        <x-icon name="chevron-right" size="16" class="text-muted"/>
                    </button>
                @empty
                    <div class="p-10 text-center text-sm text-muted">No past papers in this category. Use Import to add one.</div>
                @endforelse
            </div>
        @endif
    @else
        {{-- 3. Questions --}}
        <nav class="flex flex-wrap items-center gap-1.5 text-sm" aria-label="Breadcrumb">
            <button type="button" class="text-teal font-medium" wire:click="backToCards">{{ ['resident' => 'Residents', 'medical' => 'Medical students', 'highschool' => 'High school'][$audience] }}</button>
            <x-icon name="chevron-right" size="14" class="text-muted"/>
            <span class="font-semibold">{{ $openDepartment?->name ?? ($openPaper ? $openPaper->label().($openPaper->description ? ' · '.$openPaper->description : '') : (filled($search) ? 'Search results' : 'Filtered questions')) }}</span>
            <span class="text-muted">· {{ number_format($questions->total()) }} questions</span>
        </nav>

        <div class="grid gap-4 {{ $openDepartment ? 'lg:grid-cols-[230px_minmax(0,1fr)]' : '' }} items-start">
            @if ($openDepartment)
                <aside class="card overflow-hidden lg:sticky lg:top-6" aria-label="Subcategories">
                    @php $subBtn = fn ($on) => 'w-full text-left px-4 min-h-[42px] flex items-center justify-between gap-2 text-sm border-b border-divider cursor-pointer '.($on ? 'row-sel font-semibold' : 'hover:bg-page'); @endphp
                    <button type="button" class="{{ $subBtn(! $subcategory) }}" wire:click="$set('subcategory', null)"><span>All</span><span class="mono text-xs text-muted">{{ $subcats->sum('questions_count') + $unsortedCount }}</span></button>
                    @foreach ($subcats as $s)
                        <button type="button" wire:key="sc-{{ $s->id }}" class="{{ $subBtn($subcategory == $s->id) }}" wire:click="$set('subcategory', '{{ $s->id }}')"><span class="truncate">{{ $s->name }}</span><span class="mono text-xs text-muted">{{ $s->questions_count }}</span></button>
                    @endforeach
                    @if ($unsortedCount)
                        <button type="button" class="{{ $subBtn($subcategory === 'none') }}" wire:click="$set('subcategory', 'none')"><span class="text-amber-ink">Not sorted yet</span><span class="mono text-xs text-muted">{{ $unsortedCount }}</span></button>
                    @endif
                </aside>
            @endif

            <section class="flex flex-col gap-3 min-w-0">
                <div class="flex flex-wrap gap-2" x-data="{ more: {{ $year || $hasImage || $missing ? 'true' : 'false' }} }">
                    @foreach (['' => 'All', 'published' => 'Live', 'draft' => 'Draft', 'in_review' => 'In review', 'reported' => 'Reported'] as $k => $label)
                        <button type="button" class="chip" aria-pressed="{{ (string) $status === $k ? 'true' : 'false' }}" wire:click="$set('status', {{ $k === '' ? 'null' : "'".$k."'" }})">{{ $label }}</button>
                    @endforeach
                    <button type="button" class="chip" @click="more = !more" :aria-pressed="more.toString()"><x-icon name="settings" size="14"/>More filters</button>
                    <div x-show="more" x-cloak class="w-full flex flex-wrap gap-2">
                        <select wire:model.live="year" class="field !h-9 !w-auto text-sm"><option value="">Any year</option>@foreach ($years as $y)<option>{{ $y }}</option>@endforeach</select>
                        <select wire:model.live="missing" class="field !h-9 !w-auto text-sm">
                            <option value="">Any language</option>
                            @foreach ($locales as $code => $name)@continue($code === 'en')<option value="{{ $code }}">Missing {{ $name }}</option>@endforeach
                        </select>
                        <button type="button" class="chip" aria-pressed="{{ $hasImage ? 'true' : 'false' }}" wire:click="$toggle('hasImage')"><x-icon name="image" size="14"/>Has image</button>
                    </div>
                </div>

                <div class="card overflow-hidden">
                    @forelse ($questions as $q)
                        @php
                            $st = $q->open_reports_count ? ['Reported', 'badge-danger'] : match ($q->status) {
                                'published' => ['Live', 'badge-ok'], 'in_review' => ['In review', 'badge-warn'], default => ['Draft', 'badge-muted'],
                            };
                        @endphp
                        <button type="button" wire:click="select({{ $q->id }})" wire:key="q-{{ $q->id }}"
                                class="w-full text-left px-[18px] py-3 flex items-start gap-4 border-b border-divider cursor-pointer {{ $selected === $q->id ? 'row-sel' : 'bg-white hover:bg-page' }}">
                            <span class="mono text-xs text-muted w-20 shrink-0 pt-0.5">{{ $openPaper && $q->paper_position ? '#'.$q->paper_position : $q->code }}</span>
                            <span class="flex flex-col gap-1 min-w-0 flex-1">
                                <span class="text-sm font-medium line-clamp-2">{{ $q->getTranslation('stem', 'en') }}</span>
                                <span class="text-xs text-muted">{{ $openDepartment ? ($q->subcategory?->name ?? 'Not sorted') : $q->department?->name }}{{ ! $openPaper && $q->sourceLabel() ? ' · '.$q->sourceLabel() : '' }}{{ $q->image_path ? ' · Image' : '' }}{{ $q->is_free ? ' · Free' : '' }}</span>
                            </span>
                            <span class="badge {{ $st[1] }} shrink-0">{{ $st[0] }}</span>
                        </button>
                    @empty
                        <div class="p-10 text-center text-sm text-muted">No questions here yet.<br><button class="btn btn-light btn-sm mt-3" wire:click="newQuestion">Write the first one</button></div>
                    @endforelse
                    <div class="px-4 py-3">{{ $questions->links('pagination.admin', ['scrollTo' => false]) }}</div>
                </div>
            </section>
        </div>
    @endif

    {{-- Editor (slides in from the right) --}}
        @if ($selected || $creating)
            @php
                $state = fn ($l) => $l === 'en' ? 'ok' : (($translation_status[$l] ?? null) === 'published' ? 'ok' : (isset($translation_status[$l]) ? 'draft' : 'none'));
                $hasText = $locale === 'en' || isset($translation_status[$locale]);
                $dir = \App\Models\Language::isRtl($locale) ? 'rtl' : 'ltr';
            @endphp
            <div class="fixed inset-0 z-40 bg-navy/40" wire:click="closeEditor" aria-hidden="true"></div>
            <section class="fixed inset-y-0 right-0 z-50 w-full max-w-[720px] bg-white shadow-2xl p-6 flex flex-col gap-4 overflow-y-auto" role="dialog" aria-modal="true" aria-label="Edit question" wire:keydown.escape.window="closeEditor">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span class="flex items-center gap-3"><button type="button" class="btn btn-light btn-sm" wire:click="closeEditor" aria-label="Close"><x-icon name="x" size="16"/></button><h2 class="h-section">{{ $current ? 'Edit · '.$current->code : 'New question' }}</h2></span>
                    <div class="seg" role="tablist" aria-label="Content language">
                        @foreach ($locales as $code => $name)
                            <button type="button" role="tab" aria-selected="{{ $locale === $code ? 'true' : 'false' }}" wire:click="$set('locale', '{{ $code }}')" class="seg-btn flex items-center gap-1.5">
                                <span class="w-[7px] h-[7px] rounded-full {{ ['ok' => 'bg-teal', 'draft' => 'bg-danger-2', 'none' => 'bg-field-2'][$state($code)] }}"></span>{{ $name }}
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($hasText)
                    @if ($locale !== 'en')
                        <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-2xl bg-page text-[13px]">
                            <span>{{ $locales[$locale] }} translation is <strong>{{ ($translation_status[$locale] ?? 'draft') === 'published' ? 'published' : 'a draft' }}</strong>. Students see English until it is published.</span>
                            @if (($translation_status[$locale] ?? null) === 'published')
                                <button type="button" class="btn btn-light btn-sm" wire:click="setTranslationStatus('draft')">Unpublish</button>
                            @else
                                <button type="button" class="btn btn-teal btn-sm" wire:click="setTranslationStatus('published')">Mark ready</button>
                            @endif
                        </div>
                    @endif

                    <label class="label">Question stem
                        <textarea dir="{{ $dir }}" rows="4" class="field" wire:model="stem.{{ $locale }}"></textarea>
                        @error('stem.en')<span class="error">{{ $message }}</span>@enderror
                    </label>

                    @if ($locale === 'en')
                        <div class="flex flex-col gap-2">
                            @if ($image)
                                <img src="{{ $image->temporaryUrl() }}" alt="" class="max-h-56 rounded-2xl border border-line object-contain bg-page">
                            @elseif ($current?->image_path && ! $removeImage)
                                <img src="{{ $current->imageUrl() }}" alt="" class="max-h-56 rounded-2xl border border-line object-contain bg-page">
                            @endif
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="btn btn-light btn-sm cursor-pointer"><x-icon name="image" size="15"/>{{ $current?->image_path ? 'Replace image' : 'Add image · X-ray, ECG, slide' }}
                                    <input type="file" accept="image/*" class="sr-only" wire:model="image">
                                </label>
                                @if ($current?->image_path && ! $image)
                                    <button type="button" class="btn btn-light btn-sm" wire:click="$toggle('removeImage')">{{ $removeImage ? 'Keep image' : 'Remove image' }}</button>
                                @endif
                                <div wire:loading wire:target="image" class="text-xs text-muted">Uploading…</div>
                            </div>
                            @error('image')<span class="error">{{ $message }}</span>@enderror
                            @if ($image || ($current?->image_path && ! $removeImage))
                                <div class="grid sm:grid-cols-[1fr_160px] gap-2">
                                    <input class="field" placeholder="Caption, e.g. Lead II · 25 mm/s · 10 mm/mV" wire:model="image_caption">
                                    <select class="field" wire:model="image_type">
                                        <option value="">Image type</option>
                                        @foreach (['ecg' => 'ECG', 'xray' => 'X-ray', 'ct' => 'CT / MRI', 'histology' => 'Histology', 'photo' => 'Clinical photo', 'other' => 'Other'] as $k => $v)
                                            <option value="{{ $k }}">{{ $v }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                    @endif

                    <fieldset class="flex flex-col gap-2">
                        <legend class="text-[13px] font-semibold text-slate mb-2">Options · select the correct answer</legend>
                        @foreach (['A', 'B', 'C', 'D', 'E'] as $k)
                            <label class="flex items-center gap-3 min-h-[52px] px-3 rounded-2xl border-[1.5px] {{ $correct === $k ? 'border-teal bg-teal-soft' : 'border-line bg-white' }}">
                                <input type="radio" value="{{ $k }}" wire:model.live="correct" class="accent-teal w-4 h-4">
                                <span class="w-[30px] h-[30px] rounded-[10px] flex items-center justify-center font-semibold text-sm shrink-0 {{ $correct === $k ? 'bg-teal text-white' : 'bg-chip-2' }}">{{ $k }}</span>
                                <input dir="{{ $dir }}" class="flex-1 bg-transparent border-0 outline-0 text-sm" placeholder="{{ $k === 'E' || $k === 'D' ? 'Optional' : '' }}" wire:model="options.{{ $k }}.{{ $locale }}">
                                @if ($correct === $k)<span class="text-xs font-semibold text-teal">Correct</span>@endif
                            </label>
                        @endforeach
                        @error('options.A.en')<span class="error">{{ $message }}</span>@enderror
                        @error('options.B.en')<span class="error">{{ $message }}</span>@enderror
                        @error('correct')<span class="error">{{ $message }}</span>@enderror
                    </fieldset>

                    <label class="label">Explanation
                        <textarea dir="{{ $dir }}" rows="4" class="field" wire:model="explanation.{{ $locale }}"></textarea>
                    </label>
                @else
                    <div class="rounded-2xl bg-page px-5 py-8 flex flex-col items-center text-center gap-2">
                        <span class="font-display text-lg font-semibold">No {{ $locales[$locale] }} version yet</span>
                        <span class="text-sm text-muted max-w-md">Students using {{ $locales[$locale] }} will see the English version until a translation is published.</span>
                        <button type="button" class="btn btn-primary mt-2" wire:click="addTranslation">Add {{ $locales[$locale] }} translation</button>
                    </div>
                @endif

                <div class="grid gap-3 grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                    <label class="label">Department
                        <select class="field" wire:model.live="department_id">
                            @foreach ($departments->groupBy('audience') as $aud => $group)<optgroup label="{{ \App\Support\Audience::ALL[$aud] ?? $aud }}">@foreach ($group as $d)<option value="{{ $d->id }}">{{ $d->grade ? 'Grade '.$d->grade.' · ' : '' }}{{ $d->name }}</option>@endforeach</optgroup>@endforeach
                        </select>
                    </label>
                    <label class="label">Subcategory
                        <select class="field" wire:model.live="subcategory_id">
                            <option value="">—</option>
                            @foreach ($subcategories as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="label">Topic
                        <select class="field" wire:model="topic_id">
                            <option value="">—</option>
                            @foreach ($topics as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="label">Exam / paper
                        <select class="field" wire:model="paper_id">
                            <option value="">—</option>
                            @foreach ($papers as $p)<option value="{{ $p->id }}">{{ $p->label() }}</option>@endforeach
                        </select>
                    </label>
                    <label class="label">Year
                        <input type="number" class="field" wire:model="exam_year" placeholder="e.g. 2024">
                    </label>
                    <label class="label">Difficulty
                        <select class="field" wire:model="difficulty">
                            <option value="easy">Easy</option><option value="moderate">Moderate</option><option value="hard">Hard</option>
                        </select>
                    </label>
                </div>
                <label class="flex items-center gap-2.5 text-sm font-medium">
                    <input type="checkbox" class="accent-teal w-4 h-4" wire:model="is_free"> Free question (available without a subscription)
                </label>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-divider">
                    <span class="text-xs text-muted">
                        @if ($current)
                            Last edited by {{ $current->editor?->shortName() ?? $current->author?->shortName() ?? '—' }} · {{ $current->updated_at->diffForHumans() }}
                            @if ($current->attempts_count) · {{ number_format($current->attempts_count) }} attempts, {{ $current->correctPct() }}% correct @endif
                        @endif
                    </span>
                    <div class="flex flex-wrap gap-2">
                        @if ($current)
                            <button type="button" class="btn btn-danger" wire:click="delete" wire:confirm="Delete {{ $current->code }}? Students will no longer see it.">Delete</button>
                        @endif
                        <button type="button" class="btn btn-light" wire:click="save('draft')" wire:loading.attr="disabled">Save draft</button>
                        @can('publish content')
                            <button type="button" class="btn btn-teal" wire:click="save('publish')" wire:loading.attr="disabled">Publish</button>
                        @else
                            <button type="button" class="btn btn-teal" wire:click="save('review')" wire:loading.attr="disabled">Send for review</button>
                        @endcan
                    </div>
                </div>
            </section>
        @else
        @endif
    {{-- Import dialog --}}
    @if ($showImport)
        <div class="fixed inset-0 z-50 bg-navy/40 flex items-center justify-center p-4" wire:keydown.escape="$set('showImport', false)">
            <div class="card card-pad w-full max-w-xl flex flex-col gap-4 max-h-[92vh] overflow-y-auto">
                <div class="flex items-center justify-between"><h2 class="h-section">Import questions</h2><button type="button" wire:click="$set('showImport', false)" aria-label="Close"><x-icon name="x"/></button></div>
                <p class="text-sm text-muted"><strong>Past exam (.docx or .txt):</strong> the exported exam with its explanations. Questions already in the bank are skipped, repeats in the file are kept once, and each question is filed under a department guessed from its text (check them after).</p>
                <p class="text-sm text-muted"><strong>Spreadsheet (.xlsx or .csv):</strong> one question per row. Required columns: <span class="mono text-xs">department, stem, option_a, option_b, correct</span>. Add <span class="mono text-xs">_am</span> columns for Amharic.</p>
                <button type="button" class="btn btn-light btn-sm self-start" wire:click="downloadTemplate"><x-icon name="download" size="15"/>Download template</button>
                <input type="file" accept=".csv,.xlsx,.docx,.txt" wire:model="importFile" class="field !h-auto py-2">
                @error('importFile')<span class="error">{{ $message }}</span>@enderror
                <fieldset class="rounded-2xl border border-line p-3 flex flex-col gap-3">
                    <legend class="text-xs font-semibold text-muted px-1">Past exam files go into this paper</legend>
                    <label class="label">Paper
                        <select class="field" wire:model.live="importPaper">
                            <option value="">New paper…</option>
                            @foreach ($papers as $p)<option value="{{ $p->id }}">{{ $p->label() }}{{ $p->description ? ' · '.$p->description : '' }}</option>@endforeach
                        </select>
                        @error('importPaper')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    @if (! $importPaper)
                        <div class="grid grid-cols-2 gap-3">
                            <label class="label">Name<input class="field" wire:model="importName" placeholder="Exit Exam">@error('importName')<span class="error">{{ $message }}</span>@enderror</label>
                            <label class="label">Year<input type="number" class="field" wire:model="importYear" placeholder="2024">@error('importYear')<span class="error">{{ $message }}</span>@enderror</label>
                            <label class="label">Part / description<input class="field" wire:model="importPart" placeholder="Part 1"></label>
                            <label class="label">Category
                                <select class="field" wire:model="importCategory">@foreach (\App\Models\Paper::CATEGORIES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                            </label>
                            <label class="label">Shown to
                                <select class="field" wire:model="importAudience">@foreach (\App\Support\Audience::ALL as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                            </label>
                            <label class="label">Free questions<input type="number" min="0" class="field" wire:model="importFree"></label>
                        </div>
                        <span class="text-xs text-muted">A new paper starts as a draft. Publish it in Past papers once you have checked it.</span>
                    @endif
                </fieldset>
                <label class="label">Import as
                    <select class="field" wire:model="importStatus">
                        <option value="draft">Drafts</option>
                        <option value="in_review">Waiting for review</option>
                        @can('publish content')<option value="published">Published</option>@endcan
                    </select>
                </label>
                @if ($importResult)
                    <div class="rounded-2xl bg-page p-3 text-sm flex flex-col gap-1 max-h-48 overflow-auto">
                        <strong>{{ $importResult['created'] }} imported{{ isset($importResult['paper']) ? ' into '.$importResult['paper'] : ', '.count($importResult['errors']).' rows skipped' }}.</strong>
                        @foreach ($importResult['errors'] as $line => $msg)
                            <span class="text-xs {{ isset($importResult['paper']) ? 'text-muted' : 'text-danger' }}">{{ is_int($line) && ! isset($importResult['paper']) ? 'Row '.$line.': ' : '' }}{{ $msg }}</span>
                        @endforeach
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-light" wire:click="$set('showImport', false)">Close</button>
                    <button type="button" class="btn btn-primary" wire:click="import" wire:loading.attr="disabled" wire:target="import,importFile">Import</button>
                </div>
            </div>
        </div>
    @endif
</div>
