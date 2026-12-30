<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\FlashcardDeck;
use App\Models\Note;
use App\Models\Paper;
use App\Models\Question;
use App\Models\Subcategory;
use App\Models\User;
use App\Services\Importers\ExamFileParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads the question / note / flashcard library in database/content/library/*.json.
 *
 * Safe to run on every deploy: questions are matched by import_hash, notes by
 * department + title, decks by title, so only new items are added. Files name
 * departments and subcategories as the admin shows them; an unknown name is
 * reported and skipped (nothing is created).
 *
 * File shape:
 *   { "audience": "resident",
 *     "departments": [ { "department": "Surgery", "grade": null,
 *        "questions": [ { "sub": "Trauma", "d": "easy", "q": "...", "o": ["...", ...], "a": "B", "e": "..." } ],
 *        "notes":     [ { "sub": "Trauma", "title": "...", "body": "<p>html</p>" } ],
 *        "decks":     [ { "title": "...", "sub": null, "cards": [[front, prompt, back, detail]] } ] } ] }
 *
 * The first `free` questions of each department in a file (default 2 for
 * residents, 1 for high school, 0 for medical) are marked free.
 */
class ImportContent extends Command
{
    protected $signature = 'medalbumin:import-content
        {--path= : Folder with the JSON files (default database/content/library)}
        {--dry-run : Report only, write nothing}';

    protected $description = 'Add the question, note and flashcard library to the database, skipping items already there';

    private const FREE_PER_DEPARTMENT = ['resident' => 2, 'highschool' => 1, 'medical' => 0];

    private ?int $authorId = null;

    private array $counts = ['questions' => 0, 'notes' => 0, 'decks' => 0, 'skipped' => 0];

    public function handle(): int
    {
        $dir = $this->option('path') ?: database_path('content/library');
        $files = glob(rtrim($dir, '/\\').'/*.json') ?: [];
        if (! $files) {
            $this->warn("No content files in {$dir}.");

            return self::SUCCESS;
        }

        $this->authorId = User::query()->where('is_staff', true)->orderBy('id')->value('id');
        $this->renameOldPracticePaper();

        $failed = false;
        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (! is_array($data) || empty($data['audience']) || ! is_array($data['departments'] ?? null)) {
                $this->error(basename($file).': not a valid content file.');
                $failed = true;

                continue;
            }
            $this->line(basename($file));
            DB::transaction(function () use ($data, &$failed) {
                foreach ($data['departments'] as $block) {
                    $failed = ! $this->importDepartment($data['audience'], $block) || $failed;
                }
            });
        }

        $c = $this->counts;
        $this->info(($this->option('dry-run') ? 'Would add' : 'Added')." {$c['questions']} questions, {$c['notes']} notes, {$c['decks']} flashcard decks; {$c['skipped']} already there.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function importDepartment(string $audience, array $block): bool
    {
        $name = (string) ($block['department'] ?? '');
        $grade = $block['grade'] ?? null;
        $dept = Department::query()->where('audience', $audience)
            ->when($grade, fn ($q) => $q->where('grade', $grade))
            ->get()->first(fn (Department $d) => $d->getTranslation('name', 'en') === $name);
        if (! $dept) {
            $this->error("  Department not found: {$audience} / {$name}".($grade ? " (Grade {$grade})" : ''));

            return false;
        }

        $subs = Subcategory::query()->where('department_id', $dept->id)->get();
        $sub = function (?string $subName) use ($subs, $dept): Subcategory|false|null {
            if ($subName === null || $subName === '') {
                return null;
            }
            $found = $subs->first(fn (Subcategory $s) => $s->getTranslation('name', 'en') === $subName);
            if (! $found) {
                $this->error("  Subcategory not found in {$dept->getTranslation('name', 'en')}: {$subName}");

                return false;
            }

            return $found;
        };

        $ok = true;
        $free = self::FREE_PER_DEPARTMENT[$audience] ?? 0;
        foreach ($block['questions'] ?? [] as $i => $q) {
            $s = $sub($q['sub'] ?? null);
            if ($s === false) {
                $ok = false;

                continue;
            }
            $ok = $this->addQuestion($dept, $s, $q, $i < $free) && $ok;
        }
        foreach ($block['notes'] ?? [] as $n) {
            $s = $sub($n['sub'] ?? null);
            if ($s === false) {
                $ok = false;

                continue;
            }
            $this->addNote($dept, $s, $n);
        }
        foreach ($block['decks'] ?? [] as $d) {
            $s = $sub($d['sub'] ?? null);
            if ($s === false) {
                $ok = false;

                continue;
            }
            $this->addDeck($dept, $s, $d);
        }

        return $ok;
    }

    private function addQuestion(Department $dept, ?Subcategory $sub, array $q, bool $free): bool
    {
        $keys = array_slice(['A', 'B', 'C', 'D', 'E'], 0, count($q['o'] ?? []));
        if (count($keys) < 2 || ! in_array($q['a'] ?? null, $keys, true) || empty($q['q'])) {
            $this->error('  Skipped a malformed question: '.mb_substr((string) ($q['q'] ?? ''), 0, 60));

            return false;
        }
        $options = array_combine($keys, $q['o']);
        $hash = ExamFileParser::hash($q['q'], $options);
        if (Question::query()->withTrashed()->where('import_hash', $hash)->exists()) {
            $this->counts['skipped']++;

            return true;
        }
        $this->counts['questions']++;
        if ($this->option('dry-run')) {
            return true;
        }

        // Files list the answer anywhere (often first); store the options in a fixed
        // per-question order so the right letter is spread across A–E.
        $texts = array_values($options);
        $answer = $options[$q['a']];
        usort($texts, fn ($x, $y) => strcmp(sha1($hash.$x), sha1($hash.$y)));
        $options = array_combine($keys, $texts);
        $correct = array_search($answer, $options, true);

        $question = Question::query()->create([
            'import_hash' => $hash,
            'department_id' => $dept->id,
            'subcategory_id' => $sub?->id,
            'difficulty' => in_array($q['d'] ?? '', ['easy', 'moderate', 'hard'], true) ? $q['d'] : 'moderate',
            'stem' => ['en' => $q['q']],
            'explanation' => ['en' => (string) ($q['e'] ?? '')],
            'correct_option' => $correct,
            'status' => 'published',
            'is_free' => $free,
            'author_id' => $this->authorId,
            'published_at' => now(),
        ]);
        foreach ($options as $k => $text) {
            $question->options()->create(['key' => $k, 'text' => ['en' => $text]]);
        }

        return true;
    }

    private function addNote(Department $dept, ?Subcategory $sub, array $n): void
    {
        $title = (string) $n['title'];
        $exists = Note::query()->withTrashed()->where('department_id', $dept->id)->get(['id', 'title'])
            ->contains(fn (Note $x) => $x->getTranslation('title', 'en', false) === $title);
        if ($exists) {
            $this->counts['skipped']++;

            return;
        }
        $this->counts['notes']++;
        if ($this->option('dry-run')) {
            return;
        }
        Note::query()->create([
            'department_id' => $dept->id,
            'subcategory_id' => $sub?->id,
            'title' => ['en' => $title],
            'body' => ['en' => $n['body']],
            'read_minutes' => Note::estimateMinutes($n['body']),
            'visibility' => $n['visibility'] ?? 'all',
            'status' => 'published',
            'author_id' => $this->authorId,
            'published_at' => now(),
        ]);
    }

    private function addDeck(Department $dept, ?Subcategory $sub, array $d): void
    {
        $title = (string) $d['title'];
        $exists = FlashcardDeck::query()->where('is_official', true)->get(['id', 'title'])
            ->contains(fn (FlashcardDeck $x) => $x->getTranslation('title', 'en', false) === $title);
        if ($exists) {
            $this->counts['skipped']++;

            return;
        }
        $this->counts['decks']++;
        if ($this->option('dry-run')) {
            return;
        }
        $deck = FlashcardDeck::query()->create([
            'title' => ['en' => $title],
            'department_id' => $dept->id,
            'subcategory_id' => $sub?->id,
            'is_official' => true,
            'status' => 'published',
        ]);
        foreach ($d['cards'] as $i => [$front, $prompt, $back, $detail]) {
            $deck->cards()->create(['front' => ['en' => $front], 'prompt' => ['en' => $prompt], 'back' => ['en' => $back], 'detail' => ['en' => $detail], 'sort' => $i]);
        }
        $deck->refreshCount();
    }

    /** Earlier installs named the demo paper "Starter practice paper"; give it its real name. */
    private function renameOldPracticePaper(): void
    {
        if ($this->option('dry-run')) {
            return;
        }
        Paper::query()->where('name', 'Starter practice paper')
            ->update(['name' => 'Mixed clinical practice', 'description' => 'Questions across all major systems']);
    }
}
