<?php

namespace App\Console\Commands;

use App\Models\Paper;
use App\Models\User;
use App\Services\Importers\ExamFileImporter;
use App\Services\Importers\ExamFileParser;
use Illuminate\Console\Command;
use Throwable;

/**
 * Loads past-exam files (.txt / .docx) into the question bank.
 *
 *   php artisan medalbumin:import-exams                     every file in database/content/exams/exams.json
 *   php artisan medalbumin:import-exams path/file.docx --year=2020 --description="Part 2"
 *   … --dry-run                                            show what would be imported, write nothing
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

    protected $description = 'Import past exam papers (.txt / .docx) into the question bank, skipping questions already there';

    public function handle(ExamFileImporter $importer, ExamFileParser $parser): int
    {
        $entries = $this->argument('file') ? [[
            'path' => $this->argument('file'),
            'category' => $this->option('category'), 'name' => $this->option('name'), 'year' => $this->option('year') ? (int) $this->option('year') : null,
            'description' => $this->option('description'), 'audience' => $this->option('audience'), 'free' => (int) $this->option('free'),
            'department' => $this->option('department'),
        ]] : $this->manifest();
        if ($entries === null) {
            return self::FAILURE;
        }

        $author = User::query()->where('is_staff', true)->orderBy('id')->first();
        $failed = false;
        foreach ($entries as $e) {
            $label = trim($e['name'].' '.($e['year'] ?? '').' '.($e['description'] ?? ''));
            $this->line('');
            $this->info("{$label} ← ".basename($e['path']));
            if (! is_file($e['path'])) {
                $this->error('  File not found: '.$e['path']);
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
                    $parsed = $parser->parse($e['path']);
                    $guess = [];
                    foreach ($parsed['questions'] as $q) {
                        $slug = $e['department'] ?? $importer->guessDepartment($q['stem'], $q['explanation']);
                        $guess[$slug] = ($guess[$slug] ?? 0) + 1;
                    }
                    $this->line('  '.count($parsed['questions']).' questions found · '.$this->deptLine($guess));
                    foreach ($parsed['warnings'] as $w) {
                        $this->warn('  '.$w);
                    }

                    continue;
                }

                $paper = Paper::query()->firstOrCreate(
                    ['category' => $e['category'], 'name' => $e['name'], 'year' => $e['year'], 'description' => $e['description']],
                    ['audience' => $e['audience'] ?: 'medical', 'status' => 'published', 'is_premium' => true, 'sort' => 0],
                );
                $r = $importer->import($e['path'], $paper, $author, ['status' => $this->option('status'), 'free' => $e['free'], 'department' => $e['department']]);
                $this->line("  {$r['created']} added · {$r['skipped']} already there · paper #{$paper->id} now has ".$paper->questions()->count().' questions');
                if ($r['departments']) {
                    $this->line('  '.$this->deptLine($r['departments']));
                }
                foreach ($r['warnings'] as $w) {
                    $this->warn('  '.$w);
                }
            } catch (Throwable $ex) {
                $this->error('  '.$ex->getMessage());
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function manifest(): ?array
    {
        $path = $this->option('manifest') ?: database_path('content/exams/exams.json');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($data['papers'] ?? null)) {
            $this->error('No manifest at '.$path.' (or it is not valid JSON).');

            return null;
        }

        return array_map(fn ($p) => [
            'path' => dirname($path).DIRECTORY_SEPARATOR.$p['file'],
            'category' => $p['category'] ?? 'exit', 'name' => $p['name'] ?? 'Exit Exam', 'year' => $p['year'] ?? null,
            'description' => $p['description'] ?? null, 'audience' => $p['audience'] ?? 'medical', 'free' => (int) ($p['free'] ?? 0),
            'department' => $p['department'] ?? null,
        ], $data['papers']);
    }

    private function deptLine(array $counts): string
    {
        arsort($counts);

        return implode(' · ', array_map(fn ($slug, $n) => "{$slug} {$n}", array_keys($counts), $counts));
    }
}
