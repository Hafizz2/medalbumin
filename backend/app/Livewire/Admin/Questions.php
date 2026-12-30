<?php

namespace App\Livewire\Admin;

use App\Models\Department;
use App\Models\Language;
use App\Models\Paper;
use App\Models\Question;
use App\Models\Subcategory;
use App\Models\Topic;
use App\Services\Importers\ExamFileImporter;
use App\Services\Importers\QuestionImporter;
use App\Support\Audience;
use App\Support\Translations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Intervention\Image\Laravel\Facades\Image;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Spatie\SimpleExcel\SimpleExcelWriter;

#[Title('Question bank')]
class Questions extends AdminPage
{
    use WithFileUploads, WithPagination;

    protected ?string $permission = 'edit content';

    // Browse: category → department (or past paper) → subcategory → questions
    #[Url] public string $audience = 'medical';
    #[Url] public string $browse = 'departments';   // departments | papers
    #[Url(as: 'sub')] public ?string $subcategory = null;  // subcategory id, or 'none' for unsorted

    // Filters
    #[Url] public string $search = '';
    #[Url] public ?string $department = null;
    #[Url] public ?string $paper = null;
    #[Url] public ?string $year = null;
    #[Url] public ?string $status = null;
    #[Url] public bool $hasImage = false;
    #[Url] public ?string $missing = null;   // locale with no published translation

    // Editor
    #[Url] public ?int $selected = null;
    #[Url(as: 'new')] public bool $creating = false;
    public string $locale = 'en';
    public array $stem = [];
    public array $explanation = [];
    public array $options = [];           // ['A' => ['en' => '…', 'am' => '…'], …]
    public string $correct = 'A';
    public ?int $department_id = null;
    public ?int $subcategory_id = null;
    public ?int $topic_id = null;
    public ?int $paper_id = null;
    public ?int $exam_year = null;
    public string $difficulty = 'moderate';
    public bool $is_free = false;
    public array $translation_status = [];
    public ?string $image_caption = null;
    public ?string $image_type = null;
    public $image;                        // upload
    public bool $removeImage = false;

    // Import
    public bool $showImport = false;
    public $importFile;
    public string $importStatus = 'draft';
    public ?array $importResult = null;
    /** Past-exam files (.docx / .txt): which paper they go into. '' = create a new one from the fields below. */
    public string $importPaper = '';
    public string $importCategory = 'exit';
    public string $importName = 'Exit Exam';
    public ?int $importYear = null;
    public string $importPart = '';
    public string $importAudience = 'medical';
    public int $importFree = 0;

    public function mount(): void
    {
        if ($this->creating) {
            $this->newQuestion();
        } elseif ($this->selected) {
            $this->select($this->selected);
        }
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'department', 'paper', 'year', 'status', 'hasImage', 'missing', 'subcategory', 'audience', 'browse'], true)) {
            $this->resetPage();
        }
    }

    public function updatedAudience(): void
    {
        $this->audience = array_key_exists($this->audience, Audience::ALL) ? $this->audience : 'medical';
        $this->department = $this->paper = $this->subcategory = null;
    }

    public function updatedBrowse(): void
    {
        $this->browse = $this->browse === 'papers' ? 'papers' : 'departments';
        $this->department = $this->paper = $this->subcategory = null;
    }

    public function updatedDepartment(): void
    {
        $this->subcategory = null;
    }

    /** Breadcrumb: back to the department / paper cards. */
    public function backToCards(): void
    {
        $this->department = $this->paper = $this->subcategory = null;
        $this->search = '';
        $this->status = $this->year = $this->missing = null;
        $this->hasImage = false;
        $this->resetPage();
    }

    public function closeEditor(): void
    {
        $this->selected = null;
        $this->creating = false;
        $this->resetValidation();
    }

    public function updatedLocale(): void
    {
        if (! in_array($this->locale, Language::contentCodes(), true)) {
            $this->locale = 'en';
        }
    }

    public function updatedDepartmentId(): void
    {
        $this->subcategory_id = null;
        $this->topic_id = null;
    }

    public function updatedSubcategoryId(): void
    {
        $this->topic_id = null;
    }

    public function newQuestion(): void
    {
        $this->resetValidation();
        $this->selected = null;
        $this->creating = true;
        $this->locale = 'en';
        $this->stem = ['en' => ''];
        $this->explanation = ['en' => ''];
        $this->options = collect(['A', 'B', 'C', 'D', 'E'])->mapWithKeys(fn ($k) => [$k => ['en' => '']])->all();
        $this->correct = 'A';
        $this->department_id = $this->department ? (int) $this->department : ($this->department_id ?? Department::query()->where('audience', $this->audience)->orderBy('sort')->value('id') ?? Department::query()->orderBy('sort')->value('id'));
        $this->subcategory_id = $this->subcategory && $this->subcategory !== 'none' ? (int) $this->subcategory : null;
        $this->topic_id = $this->exam_year = null;
        $this->paper_id = $this->paper ? (int) $this->paper : null;
        $this->difficulty = 'moderate';
        $this->is_free = false;
        $this->translation_status = [];
        $this->image_caption = $this->image_type = null;
        $this->image = null;
        $this->removeImage = false;
    }

    public function select(int $id): void
    {
        $q = Question::query()->with('options')->findOrFail($id);
        $this->resetValidation();
        $this->selected = $q->id;
        $this->creating = false;
        $this->stem = $q->getTranslations('stem');
        $this->explanation = $q->getTranslations('explanation');
        $this->options = collect(['A', 'B', 'C', 'D', 'E'])->mapWithKeys(fn ($k) => [$k => $q->options->firstWhere('key', $k)?->getTranslations('text') ?? ['en' => '']])->all();
        $this->correct = $q->correct_option;
        $this->department_id = $q->department_id;
        $this->subcategory_id = $q->subcategory_id;
        $this->topic_id = $q->topic_id;
        $this->paper_id = $q->paper_id;
        $this->exam_year = $q->exam_year;
        $this->difficulty = $q->difficulty;
        $this->is_free = $q->is_free;
        $this->translation_status = $q->translation_status ?? [];
        $this->image_caption = $q->image_caption;
        $this->image_type = $q->image_type;
        $this->image = null;
        $this->removeImage = false;
        if ($this->locale !== 'en' && $q->translationState($this->locale) === 'none') {
            $this->locale = 'en';
        }
    }

    public function addTranslation(): void
    {
        $l = $this->locale;
        $this->stem[$l] = $this->stem['en'] ?? '';
        $this->explanation[$l] = $this->explanation['en'] ?? '';
        foreach ($this->options as $k => $t) {
            $this->options[$k][$l] = $t['en'] ?? '';
        }
        $this->translation_status[$l] = 'draft';
    }

    public function setTranslationStatus(string $status): void
    {
        abort_unless(in_array($status, ['draft', 'published'], true) && $this->locale !== 'en', 422);
        $this->translation_status[$this->locale] = $status;
    }

    /** $action: draft | review | publish */
    public function save(string $action = 'draft'): void
    {
        $user = auth()->user();
        if ($action === 'publish' && ! $user->can('publish content')) {
            $action = 'review';
        }

        $filledKeys = collect($this->options)->filter(fn ($t) => filled($t['en'] ?? null))->keys();
        $this->validate([
            'stem.en' => ['required', 'string', 'max:5000'],
            'explanation.en' => ['nullable', 'string', 'max:10000'],
            'options.A.en' => ['required', 'string', 'max:1000'],
            'options.B.en' => ['required', 'string', 'max:1000'],
            'options.*.*' => ['nullable', 'string', 'max:1000'],
            'correct' => ['required', Rule::in($filledKeys->all())],
            'department_id' => ['required', 'exists:departments,id'],
            'subcategory_id' => ['nullable', Rule::exists('subcategories', 'id')->where('department_id', $this->department_id)],
            'topic_id' => ['nullable', Rule::exists('topics', 'id')->where('subcategory_id', $this->subcategory_id)],
            'paper_id' => ['nullable', 'exists:papers,id'],
            'exam_year' => ['nullable', 'integer', 'between:1990,2100'],
            'difficulty' => ['required', 'in:easy,moderate,hard'],
            'image' => ['nullable', 'image', 'max:8192'],
            'image_caption' => ['nullable', 'string', 'max:190'],
            'image_type' => ['nullable', 'in:ecg,xray,ct,histology,photo,other'],
        ], ['correct.in' => 'The correct answer must be one of the filled options.']);

        $q = $this->selected ? Question::query()->findOrFail($this->selected) : new Question(['author_id' => $user->id]);
        $clean = fn (array $t) => Translations::clean($t);
        $this->translation_status = array_intersect_key($this->translation_status, array_flip(Language::contentCodes()));

        DB::transaction(function () use ($q, $action, $user, $filledKeys, $clean) {
            $paper = $this->paper_id ? Paper::query()->find($this->paper_id) : null;
            $q->fill([
                'department_id' => $this->department_id,
                'subcategory_id' => $this->subcategory_id,
                'topic_id' => $this->topic_id,
                'paper_id' => $this->paper_id,
                'exam_year' => $this->exam_year ?: $paper?->year,
                'difficulty' => $this->difficulty,
                'is_free' => $this->is_free,
                'correct_option' => $this->correct,
                'translation_status' => $this->translation_status ?: null,
                'image_caption' => $this->image_caption,
                'image_type' => $this->image_type,
                'updated_by' => $user->id,
                'status' => match ($action) {
                    'publish' => 'published',
                    'review' => 'in_review',
                    default => $q->exists && $q->status === 'published' ? 'published' : 'draft',
                },
            ]);
            $q->replaceTranslations('stem', $clean($this->stem));
            $q->replaceTranslations('explanation', $clean($this->explanation));
            if ($q->status === 'published' && ! $q->published_at) {
                $q->published_at = now();
            }
            if ($paper && ! $q->paper_position) {
                $q->paper_position = (int) $paper->questions()->max('paper_position') + 1;
            }

            if ($this->removeImage && $q->image_path) {
                Storage::disk('public')->delete($q->image_path);
                $q->image_path = null;
            }
            if ($this->image) {
                // Re-encode: strips metadata and keeps images light for slow connections.
                $path = 'questions/'.now()->format('Y/m').'/'.uniqid().'.jpg';
                Storage::disk('public')->put($path, (string) Image::read($this->image->getRealPath())->scaleDown(1600, 1600)->toJpeg(85));
                $q->image_path && Storage::disk('public')->delete($q->image_path);
                $q->image_path = $path;
            }
            $q->save();

            $q->options()->whereNotIn('key', $filledKeys)->delete();
            foreach ($filledKeys as $k) {
                $option = $q->options()->firstOrNew(['key' => $k]);
                $option->replaceTranslations('text', $clean($this->options[$k]));
                $option->save();
            }
        });

        $this->selected = $q->id;
        $this->creating = false;
        $this->image = null;
        $this->removeImage = false;
        $this->toast(match ($q->status) {
            'published' => 'Published — students can see it now.',
            'in_review' => 'Sent for review.',
            default => 'Draft saved.',
        });
    }

    public function delete(): void
    {
        if ($this->selected) {
            Question::query()->findOrFail($this->selected)->delete();
            $this->toast('Question deleted.');
            $this->selected = null;
            $this->newQuestion();
            $this->creating = false;
        }
    }

    public function import(QuestionImporter $importer, ExamFileImporter $exams): void
    {
        $this->validate([
            'importFile' => ['required', 'file', 'extensions:csv,txt,xlsx,docx', 'max:20480'],
            'importStatus' => ['required', 'in:draft,in_review,published'],
        ]);
        $status = $this->importStatus === 'published' && ! auth()->user()->can('publish content') ? 'in_review' : $this->importStatus;

        // A past-exam export (Word, or text with "QUESTION 1" headings) goes into one paper.
        $extension = strtolower($this->importFile->getClientOriginalExtension());
        if ($extension === 'docx' || ($extension === 'txt' && preg_match('/^QUESTION\s+\d+\s*$/m', (string) file_get_contents($this->importFile->getRealPath())))) {
            $this->validate([
                'importPaper' => ['nullable', 'exists:papers,id'],
                'importCategory' => ['required_without:importPaper', 'in:'.implode(',', array_keys(Paper::CATEGORIES))],
                'importName' => ['required_without:importPaper', 'string', 'max:120'],
                'importYear' => ['required_without:importPaper', 'nullable', 'integer', 'min:1990', 'max:2100'],
                'importPart' => ['nullable', 'string', 'max:120'],
                'importAudience' => ['required', 'in:'.implode(',', array_keys(Audience::ALL))],
                'importFree' => ['integer', 'min:0', 'max:500'],
            ]);
            $paper = $this->importPaper
                ? Paper::query()->findOrFail($this->importPaper)
                : Paper::query()->firstOrCreate(
                    ['category' => $this->importCategory, 'name' => $this->importName, 'year' => $this->importYear, 'description' => $this->importPart ?: null],
                    ['audience' => $this->importAudience, 'status' => 'draft', 'is_premium' => true],
                );
            try {
                $r = $exams->import($this->importFile->getRealPath(), $paper, auth()->user(), ['status' => $status, 'free' => $this->importFree], $extension);
            } catch (\Throwable $e) {
                $this->addError('importFile', $e->getMessage());

                return;
            }
            $this->importResult = [
                'created' => $r['created'],
                'errors' => array_merge($r['skipped'] ? ['Already in the bank' => $r['skipped'].' questions skipped.'] : [], $r['warnings']),
                'paper' => $paper->label().($paper->description ? ' · '.$paper->description : '').($paper->status === 'draft' ? ' (paper is a draft: publish it in Past papers & flashcards)' : ''),
            ];
            $this->importFile = null;
            $this->toast($r['created'].' questions imported into '.$paper->label().'.');

            return;
        }
        $ext = strtolower($this->importFile->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';

        $this->importResult = $importer->import($this->importFile->getRealPath(), auth()->user(), $status, $ext);
        $this->importFile = null;
        $this->toast($this->importResult['created'].' questions imported.');
    }

    public function downloadTemplate()
    {
        $path = storage_path('app/private/question-import-template.csv');
        @mkdir(dirname($path), 0775, true);
        // Header row comes from the keys; one example row the editors can overwrite.
        $writer = SimpleExcelWriter::create($path);
        $writer->addRow(array_combine(QuestionImporter::COLUMNS, [
            'Internal Medicine', 'Cardiology', 'Acute coronary syndrome', '', '2024', 'moderate',
            'Example stem…', 'Option A', 'Option B', 'Option C', 'Option D', '', 'C', 'Why C is correct…', 'no',
            '', '', '', '', '', '', '',
        ]));
        $writer->close();

        return response()->download($path, 'medalbumin-questions-template.csv');
    }

    public function render()
    {
        $inAudience = fn ($q) => $q->whereHas('department', fn ($d) => $d->where('audience', $this->audience));
        $published = fn ($q) => $q->where('status', 'published');
        $notPublished = fn ($q) => $q->where('status', '!=', 'published');

        // The list only shows once a department or paper is open, or while searching / filtering.
        $showList = $this->department || $this->paper || filled($this->search) || $this->status || $this->hasImage || $this->missing || $this->year;

        $questions = $showList ? Question::query()->with(['department', 'subcategory', 'paper'])
            ->withCount(['reports as open_reports_count' => fn ($q) => $q->where('status', 'open')])
            ->when(! $this->department && ! $this->paper, $inAudience)
            ->when($this->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('code', 'like', "%{$s}%")->orWhere('stem', 'like', "%{$s}%")))
            ->when($this->department, fn ($q, $d) => $q->where('department_id', $d))
            ->when($this->subcategory === 'none', fn ($q) => $q->whereNull('subcategory_id'))
            ->when($this->subcategory && $this->subcategory !== 'none', fn ($q) => $q->where('subcategory_id', $this->subcategory))
            ->when($this->paper, fn ($q, $p) => $q->where('paper_id', $p))
            ->when($this->year, fn ($q, $y) => $q->where('exam_year', $y))
            ->when($this->status === 'reported', fn ($q) => $q->whereHas('reports', fn ($r) => $r->where('status', 'open')))
            ->when($this->status && $this->status !== 'reported', fn ($q) => $q->where('status', $this->status))
            ->when($this->hasImage, fn ($q) => $q->whereNotNull('image_path'))
            ->when($this->missing, fn ($q, $l) => $q->where(fn ($w) => $w->whereNull('translation_status->'.$l)->orWhere('translation_status->'.$l, '!=', 'published')))
            ->when($this->paper, fn ($q) => $q->orderBy('paper_position'), fn ($q) => $q->latest('id'))
            ->paginate(25) : null;

        $openDepartment = $this->department ? Department::query()->find($this->department) : null;
        $openPaper = $this->paper ? Paper::query()->find($this->paper) : null;

        $current = $this->selected ? Question::query()->with(['editor', 'author'])->find($this->selected) : null;
        $allDepartments = Department::query()->orderBy('audience')->orderBy('grade')->orderBy('sort')->get();

        return view('livewire.admin.questions', [
            'questions' => $questions,
            'current' => $current,
            'openDepartment' => $openDepartment,
            'openPaper' => $openPaper,
            'audienceCounts' => Question::query()->join('departments', 'departments.id', '=', 'questions.department_id')
                ->whereNull('questions.deleted_at')->groupBy('departments.audience')->selectRaw('departments.audience, COUNT(*) n')->pluck('n', 'audience'),
            'reportedCount' => Question::query()->whereHas('reports', fn ($r) => $r->where('status', 'open'))->count(),
            'deptCards' => $this->browse === 'departments' && ! $showList
                ? Department::query()->where('audience', $this->audience)
                    ->withCount(['questions', 'questions as published_count' => $published, 'questions as pending_count' => $notPublished])
                    ->orderBy('grade')->orderBy('sort')->get()
                : collect(),
            'paperCards' => $this->browse === 'papers' && ! $showList
                ? Paper::query()->where('audience', $this->audience)
                    ->withCount(['questions', 'questions as pending_count' => $notPublished])
                    ->orderByDesc('year')->orderBy('name')->get()
                : collect(),
            'subcats' => $openDepartment
                ? Subcategory::query()->where('department_id', $openDepartment->id)->withCount('questions')->orderBy('sort')->get()
                : collect(),
            'unsortedCount' => $openDepartment ? Question::query()->where('department_id', $openDepartment->id)->whereNull('subcategory_id')->count() : 0,
            'departments' => $allDepartments,
            'subcategories' => $this->department_id ? Subcategory::query()->where('department_id', $this->department_id)->orderBy('sort')->get() : collect(),
            'topics' => $this->subcategory_id ? Topic::query()->where('subcategory_id', $this->subcategory_id)->orderBy('sort')->get() : collect(),
            'papers' => Paper::query()->orderBy('category')->orderByDesc('year')->get(),
            'years' => Question::query()->whereNotNull('exam_year')->distinct()->orderByDesc('exam_year')->pluck('exam_year'),
            'locales' => Language::options(),
        ]);
    }
}
