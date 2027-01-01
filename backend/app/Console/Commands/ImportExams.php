<?php

namespace App\Console\Commands;

use App\Models\Paper;
use App\Models\User;
use App\Services\Importers\ExamFileImporter;
use App\Services\Importers\ExamFileParser;
use Illuminate\Console\Command;
use Throwable;

/**
 * Loads question files (.txt / .docx) into the question bank.
 *
 *   php artisan medalbumin:import-exams                     every file in database/content/exams/exams.json
 *   php artisan medalbumin:import-exams path/file.docx --year=2020 --description="Part 2"
 *   … --dry-run                                            show what would be imported, write nothing
 *
 * The manifest has two lists:
 *  - papers:      past exam papers. Each file becomes one paper of its audience.
 *  - departments: question files for one department (+ subcategory) of an audience, no paper.
 *                 "paper_place": [department slug, subcategory] says where the same question goes
 *                 in the papers' audience, so paper questions are filed by topic instead of guessed.
 *                 Paper questions nobody has edited since import are filed again the same way.
 */
class ImportExams extends Command
{
    protected $signature = 'medalbumin:import-exams
        {file? : One exam file; leave out to use the manifest}
        {--manifest= : Path to the manifest (default database/content/exams/exams.json)}
        {--category=exit} {--name=Exit Exam} {--year=} {--description=} {--audience=medical} {--free=0}
        {--department= : Put every question in this department slug instead of guessing}
        {--status=published : draft | in_review | published}
        {--dry-run : Parse and report only}';

    protected $description = 'Import past exam papers and department question files (.txt / .docx), skipping questions already there';

    public function handle(ExamFileImporter $importer, ExamFileParser $parser): int
    {
        if ($this->argument('file')) {
            $papers = [[
                'path' => $this->argument('file'),
                'category' => $this->option('category'), 'name' => $this->option('name'), 'year' => $this->option('year') ? (int) $this->option('year') : null,
                'description' => $this->option('description'), 'audience' => $this->option('audience'), 'free' => (int) $this->option('free'),
                'department' => $this->option('department'), 'order' => 'file', 'status' => null,
            ]];
            $departments = [];
        } else {
            $manifest = $this->manifest();
            if ($manifest === null) {
                return self::FAILURE;
            }
            [$papers, $departments] = $manifest;
        }

        $author = User::query()->where('is_staff', true)->orderBy('id')->first();
        $failed = false;

        // Where the department files put each question, for the papers' audience.
        $hintFiles = array_values(array_filter(array_map(fn ($d) => isset($d['paper_place'][0]) && is_file($d['path'])
            ? ['path' => $d['path'], 'department' => $d['paper_place'][0], 'subcategory' => $d['paper_place'][1] ?? null] : null, $departments)));
        $hints = $hintFiles ? $importer->hintsFrom($hintFiles) : [];

        foreach ($papers as $e) {
            $label = trim($e['name'].' '.($e['year'] ?? '').' '.($e['description'] ?? ''));
            $this->line('');
            $this->info("{$label} ← ".basename($e['path']));
            if (! $this->checkFile($e['path'])) {
                $failed = true;

                continue;
            }
            if (! in_array($e['category'], array_keys(Paper::CATEGORIES), true)) {
                $this->error('  Unknown category “'.$e['category'].'”.');
                $failed = true;

                continue;
            }

            try {
                if ($this->option('dry-run')) {
                    $this->dryRun($parser, $importer, $e['path'], $e['department'] ?? null, $hints);

                    continue;
                }
                $paper = Paper::query()->firstOrCreate(
                    ['category' => $e['category'], 'name' => $e['name'], 'year' => $e['year'], 'description' => $e['description']],
                    ['audience' => $e['audience'] ?: 'medical', 'status' => 'published', 'is_premium' => true, 'sort' => 0],
                );
                $r = $importer->import($e['path'], $paper, $author, [
                    'status' => $e['status'] ?? $this->option('status'), 'free' => $e['free'], 'department' => $e['department'], 'order' => $e['order'], 'hints' => $hints,
                ]);
                $this->line("  {$r['created']} added · {$r['skipped']} already there · paper #{$paper->id} now has ".$paper->questions()->count().' questions');
                $this->report($r);
            } catch (Throwable $ex) {
                $this->error('  '.$ex->getMessage());
                $failed = true;
            }
        }

        foreach ($departments as $d) {
            $this->line('');
            $this->info("{$d['audience']} · {$d['department']}".($d['subcategory'] ? " › {$d['subcategory']}" : '').' ← '.basename($d['path']));
            if (! $this->checkFile($d['path'])) {
                $failed = true;

                continue;
            }
            try {
                if ($this->option('dry-run')) {
                    $this->dryRun($parser, $importer, $d['path'], $d['department'], []);

                    continue;
                }
                $r = $importer->import($d['path'], null, $author, [
                    'status' => $d['status'] ?? $this->option('status'), 'free' => $d['free'], 'audience' => $d['audience'],
                    'department' => $d['department'], 'subcategory' => $d['subcategory'],
                ]);
                $this->line("  {$r['created']} added · {$r['skipped']} already there");
                $this->report($r, departments: false);
            } catch (Throwable $ex) {
                $this->error('  '.$ex->getMessage());
                $failed = true;
            }
        }

        if ($hints && ! $this->option('dry-run')) {
            $audiences = array_unique(array_map(fn ($p) => $p['audience'] ?: 'medical', $papers));
            $moved = array_sum(array_map(fn ($a) => $importer->reclassify($a, $hints), $audiences));
            $this->line('');
            $this->info("Filed {$moved} unedited past-paper questions under their department topics.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function checkFile(string $path): bool
    {
        if (is_file($path)) {
            return true;
        }
        $this->error('  File not found: '.$path);

        return false;
    }

    private function dryRun(ExamFileParser $parser, ExamFileImporter $importer, string $path, ?string $department, array $hints): void
    {
        $parsed = $parser->parse($path);
        $guess = [];
        $hinted = 0;
        foreach ($parsed['questions'] as $q) {
            $hint = $hints[ExamFileImporter::hintKey($q['stem'])] ?? null;
            $hint && $hinted++;
            $slug = $department ?? ($hint[0] ?? $importer->guessDepartment($q['stem'], $q['explanation']));
            $guess[$slug] = ($guess[$slug] ?? 0) + 1;
        }
        $this->line('  '.count($parsed['questions']).' questions found'.($hints ? " ({$hinted} filed by the department files)" : '').' · '.$this->deptLine($guess));
        foreach ($parsed['warnings'] as $w) {
            $this->warn('  '.$w);
        }
    }

    private function report(array $r, bool $departments = true): void
    {
        if ($departments && $r['departments']) {
            $this->line('  '.$this->deptLine($r['departments']));
        }
        foreach ($r['warnings'] as $w) {
            $this->warn('  '.$w);
        }
    }

    /** @return array{0: list<array>, 1: list<array>}|null */
    private function manifest(): ?array
    {
        $path = $this->option('manifest') ?: database_path('content/exams/exams.json');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($data['papers'] ?? null)) {
            $this->error('No manifest at '.$path.' (or it is not valid JSON).');

            return null;
        }
        $dir = dirname($path).DIRECTORY_SEPARATOR;

        $papers = array_map(fn ($p) => [
            'path' => $dir.$p['file'],
            'category' => $p['category'] ?? 'exit', 'name' => $p['name'] ?? 'Exit Exam', 'year' => $p['year'] ?? null,
            'description' => $p['description'] ?? null, 'audience' => $p['audience'] ?? 'medical', 'free' => (int) ($p['free'] ?? 0),
            'department' => $p['department'] ?? null, 'order' => $p['order'] ?? 'file', 'status' => $p['status'] ?? null,
        ], $data['papers']);
        $departments = array_map(fn ($d) => [
            'path' => $dir.$d['file'], 'audience' => $d['audience'] ?? 'resident', 'department' => $d['department'],
            'subcategory' => $d['subcategory'] ?? null, 'free' => (int) ($d['free'] ?? 0), 'paper_place' => $d['paper_place'] ?? null,
            'status' => $d['status'] ?? null,
        ], $data['departments'] ?? []);

        return [$papers, $departments];
    }

    private function deptLine(array $counts): string
    {
        arsort($counts);

        return implode(' · ', array_map(fn ($slug, $n) => "{$slug} {$n}", array_keys($counts), $counts));
    }
}
