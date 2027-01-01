<?php

namespace App\Services\Importers;

use App\Models\Department;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imports a past-exam file (see ExamFileParser) into one paper. Each question is filed under a
 * department guessed from its wording; staff can move it later in Admin → Question bank.
 * Safe to run again: questions already in the database (same fingerprint) are skipped.
 */
class ExamFileImporter
{
    /** Department slug → words that point to it. The first department is the fallback. */
    public const KEYWORDS = [
        'internal-medicine' => ['hiv', 'haart', 'diabet', 'hypertens', 'heart failure', 'tuberculosis', 'anemia', 'anaemia', 'pneumonia', 'renal', 'kidney', 'liver', 'hepat', 'malaria', 'fever', 'cough', 'dyspnea', 'palpitation', 'stroke', 'seizure', 'thyroid', 'cbc', 'creatinine', 'medical ward', 'medical opd'],
        'obstetrics-gynecology' => ['gravida', 'primigravida', 'multigravida', ' para ', 'pregnan', 'gestation', 'labor', 'labour', 'cesarean', 'caesarean', 'postpartum', 'antenatal', ' anc', 'menstru', 'menorrhagia', 'metrorrhagia', 'amenorrh', 'cervical dilat', 'cervix', 'uterus', 'uterine', 'ovarian', 'ovary', 'adnexa', 'contracept', 'abortion', 'endometri', 'vaginal', 'vagina', 'fetal', 'fetus', 'pelvic organ prolapse', 'pop-q', 'menopaus', 'placenta', 'preeclampsia', 'eclampsia', 'trimester'],
        'pediatrics-child-health' => ['neonate', 'newborn', 'infant', 'toddler', 'child', 'months old', 'month old', 'days old', 'hours old', 'month-old', 'day-old', 'hour-old', 'immuniz', 'breastfe', 'developmental milestone', 'kwashiorkor', 'marasmus', 'apgar'],
        'surgery' => ['operated', 'surgery', 'surgical', 'post-op', 'postop', 'post op', 'fracture', 'trauma', 'accident', 'injury', 'injured', 'burn', 'laparotomy', 'hernia', 'appendic', 'wound', 'obstruction', 'prostatectomy', 'atls', 'cholecyst', 'gangren', 'volvulus', 'anastomosis', 'fasciotomy', 'compartment syndrome', 'resection', 'stab', 'stabbed', 'burns', 'gunshot', 'fell from', 'fall down', 'splint'],
        'minor-clinicals' => ['ear', 'otoscop', 'tympanic', 'tinnitus', 'hearing', 'nasal', 'epistaxis', 'tonsil', 'larynx', 'laryn', 'pharyn', 'eye', 'visual acuity', 'cornea', 'corneal', 'eyelid', 'chalazion', 'conjunctiv', 'glaucoma', 'cataract', 'photophobia', 'skin', 'rash', 'dermat', 'vitiligo', 'pruritic', 'itchy', 'bullous', 'plaque', 'macule', 'papule', 'psychiatr', 'schizophren', 'depress', 'suicid', 'hallucinat', 'delusion', 'anxiety', 'bipolar', 'psychosis', 'anesthe', 'intubat', 'lidocaine'],
        'public-health' => ['prevalence', 'incidence', 'sensitivity and specificity', 'study design', 'cohort', 'case-control', 'case control', 'epidemiolog', 'biostatist', 'health policy', 'outbreak', 'primary health care', 'health extension', 'confidence interval', 'p-value', 'randomized', 'screening program'],
    ];

    /** Weight per match: obstetric and paediatric words are decisive, others count once. */
    private const WEIGHT = ['internal-medicine' => 1, 'obstetrics-gynecology' => 2, 'pediatrics-child-health' => 2, 'surgery' => 1.5, 'minor-clinicals' => 1, 'public-health' => 1.5];

    public function __construct(private readonly ExamFileParser $parser) {}

    /**
     * Imports one file. With a paper, the questions become that paper (in file order, or by their
     * number with order=number). Without one, they go to `department` (+ `subcategory`) of `audience`.
     *
     * Options: status, free (first N are free), department (slug), subcategory (name; created when
     * missing), audience (no paper), order (file|number), hints (see hintKey(): where questions with
     * the same stem are filed in the department files).
     *
     * Skips questions already in the bank: the same fingerprint anywhere, or, outside papers, the
     * same stem and choices in any order within the audience (the department files repeat the
     * papers with shuffled choices).
     *
     * @return array{created:int, skipped:int, warnings:list<string>, departments:array<string,int>}
     */
    public function import(string $path, ?Paper $paper, User|null $author, array $options = [], ?string $extension = null): array
    {
        $status = $options['status'] ?? 'published';
        $free = (int) ($options['free'] ?? 0);
        $audience = $paper?->audience ?: ($options['audience'] ?? 'medical');
        $hints = $options['hints'] ?? [];
        $parsed = $this->parser->parse($path, $extension);
        if (($options['order'] ?? 'file') === 'number') {
            usort($parsed['questions'], fn ($a, $b) => ($a['number'] ?? 0) <=> ($b['number'] ?? 0));
        }

        $depts = Department::query()->where('audience', $audience)->get()->keyBy('slug');
        if ($depts->isEmpty()) {
            throw new RuntimeException('No departments for this paper’s audience. Run the seeders first.');
        }
        $fixed = ($options['department'] ?? null) ? $depts->get($options['department']) : null;
        if (($options['department'] ?? null) && ! $fixed) {
            throw new RuntimeException('Unknown department “'.$options['department'].'”.');
        }
        if (! $paper && ! $fixed) {
            throw new RuntimeException('A file without a paper needs a department.');
        }
        // Created on the first question that lands in it, so a file of repeats leaves no empty section.
        $subName = $fixed ? ($options['subcategory'] ?? null) : null;
        $fixedSub = null;
        $loose = $paper ? null : $this->looseKeys($audience);

        $created = 0;
        $skipped = 0;
        $byDept = [];
        $position = $paper ? (int) $paper->questions()->max('paper_position') : 0;
        $made = 0;

        DB::transaction(function () use ($parsed, $paper, $author, $status, $free, $depts, $fixed, $subName, &$fixedSub, $hints, $audience, &$loose, &$created, &$skipped, &$byDept, &$position, &$made) {
            foreach ($parsed['questions'] as $q) {
                $hash = ExamFileParser::hash($q['stem'], $q['options']);
                // Outside papers the fingerprint is per audience: residents get their own copy of a question
                // that is also in a medical-students paper.
                $paper || $hash = hash('sha256', 'audience:'.$audience.'|'.$hash);
                $looseKey = self::looseKey($q['stem'], $q['options']);
                if (Question::query()->withTrashed()->where('import_hash', $hash)->exists() || ($loose !== null && isset($loose[$looseKey]))) {
                    $skipped++;

                    continue;
                }
                if ($fixed && $subName !== null && $fixedSub === null) {
                    $fixedSub = $this->subcategory($fixed, $subName);
                }
                [$dept, $sub] = $fixed ? [$fixed, $fixedSub] : $this->placeFor($q, $depts, $hints);
                $byDept[$dept->slug] = ($byDept[$dept->slug] ?? 0) + 1;

                $question = Question::query()->create([
                    'import_hash' => $hash,
                    'department_id' => $dept->id,
                    'subcategory_id' => $sub?->id,
                    'paper_id' => $paper?->id,
                    'paper_position' => $paper ? ++$position : null,
                    'exam_year' => $paper?->year,
                    'difficulty' => 'moderate',
                    'stem' => ['en' => $q['stem']],
                    'explanation' => $q['explanation'] !== '' ? ['en' => $q['explanation']] : null,
                    'correct_option' => $q['correct'],
                    'status' => $status,
                    'is_free' => ++$made <= $free,
                    'author_id' => $author?->id,
                    'updated_by' => $author?->id,
                    'published_at' => $status === 'published' ? now() : null,
                ]);
                foreach ($q['options'] as $key => $text) {
                    $question->options()->create(['key' => $key, 'text' => ['en' => $text]]);
                }
                $loose !== null && $loose[$looseKey] = true;
                $created++;
            }
        });

        return ['created' => $created, 'skipped' => $skipped, 'warnings' => $parsed['warnings'], 'departments' => $byDept];
    }

    /**
     * Where the department files put each stem: hintKey(stem) → [department slug, subcategory name|null].
     * Entries map each department file to a department of another audience (e.g. the medical one).
     *
     * @param  list<array{path:string, department:string, subcategory?:string|null}>  $files
     * @return array<string, array{0:string, 1:?string}>
     */
    public function hintsFrom(array $files): array
    {
        $hints = [];
        foreach ($files as $f) {
            foreach ($this->parser->parse($f['path'])['questions'] as $q) {
                $hints[self::hintKey($q['stem'])] ??= [$f['department'], $f['subcategory'] ?? null];
            }
        }

        return $hints;
    }

    /**
     * Files questions of past papers again from the hints, when nobody has edited them since they
     * were imported (their guessed department may be wrong). Returns how many moved.
     */
    public function reclassify(string $audience, array $hints): int
    {
        if (! $hints) {
            return 0;
        }
        $depts = Department::query()->where('audience', $audience)->get()->keyBy('slug');
        $moved = 0;
        Question::query()->whereNotNull('paper_id')->whereNotNull('import_hash')->whereIn('department_id', $depts->pluck('id'))
            ->whereColumn('updated_at', 'created_at')
            ->chunkById(200, function ($questions) use ($depts, $hints, &$moved) {
                foreach ($questions as $question) {
                    $hint = $hints[self::hintKey($question->getTranslation('stem', 'en'))] ?? null;
                    $dept = $hint ? $depts->get($hint[0]) : null;
                    if (! $dept) {
                        continue;
                    }
                    $sub = $hint[1] ? $this->subcategory($dept, $hint[1]) : null;
                    if ($question->department_id !== $dept->id || $question->subcategory_id !== $sub?->id) {
                        // Keep updated_at = created_at so a later run still sees it as unedited.
                        Question::query()->whereKey($question->id)->update(['department_id' => $dept->id, 'subcategory_id' => $sub?->id]);
                        $moved++;
                    }
                }
            });

        return $moved;
    }

    /** Same stem and choices, in any order. */
    public static function looseKey(string $stem, array $options): string
    {
        $norm = fn (string $s) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s));
        $opts = array_map($norm, array_values($options));
        sort($opts);

        return hash('sha256', $norm($stem).'|'.implode('|', $opts));
    }

    /** A stem, whatever its spacing and punctuation. */
    public static function hintKey(string $stem): string
    {
        return hash('sha256', preg_replace('/[^a-z0-9]+/', '', mb_strtolower($stem)));
    }

    /** @return array{0: Department, 1: ?\App\Models\Subcategory} */
    private function placeFor(array $q, $depts, array $hints): array
    {
        $hint = $hints[self::hintKey($q['stem'])] ?? null;
        if ($hint && ($dept = $depts->get($hint[0]))) {
            return [$dept, $hint[1] ? $this->subcategory($dept, $hint[1]) : null];
        }

        return [$depts->get($this->guessDepartment($q['stem'], $q['explanation'])) ?? $depts->first(), null];
    }

    /** The department's subcategory with this name (any case), created when missing. */
    private function subcategory(Department $dept, string $name): \App\Models\Subcategory
    {
        $existing = $dept->subcategories()->get()->first(fn ($s) => mb_strtolower($s->getTranslation('name', 'en')) === mb_strtolower($name));

        return $existing ?? $dept->subcategories()->firstOrCreate(['slug' => Str::slug($name)], [
            'name' => ['en' => $name], 'sort' => (int) $dept->subcategories()->max('sort') + 1,
        ]);
    }

    /** looseKey → true for every question of the audience. @return array<string, bool> */
    private function looseKeys(string $audience): array
    {
        $keys = [];
        Question::query()->withTrashed()->whereIn('department_id', Department::query()->where('audience', $audience)->select('id'))
            ->with('options')->chunkById(500, function ($questions) use (&$keys) {
                foreach ($questions as $q) {
                    $keys[self::looseKey($q->getTranslation('stem', 'en'), $q->options->mapWithKeys(fn ($o) => [$o->key => $o->getTranslation('text', 'en')])->all())] = true;
                }
            });

        return $keys;
    }

    /** Best-guess department slug for a question. */
    public function guessDepartment(string $stem, string $explanation = ''): string
    {
        // The stem only: explanations mention other conditions, and "denies trauma" is no trauma.
        $text = ' '.mb_strtolower(preg_replace('/\\b(denies|denied|no history of|without)\\s+[^.,;]*/i', '', $stem)).' ';
        $score = [];
        foreach (self::KEYWORDS as $slug => $words) {
            foreach ($words as $w) {
                $w = trim($w);
                // Short words must match whole (so "ear" is not found in "year"); longer ones as a word start.
                $pattern = '/\\b'.preg_quote($w, '/').(mb_strlen($w) <= 4 ? '\\b' : '').'/u';
                if (preg_match($pattern, $text)) {
                    $score[$slug] = ($score[$slug] ?? 0) + (self::WEIGHT[$slug] ?? 1);
                }
            }
        }
        // Age in the stem: under 15 years, or any age in days/weeks/months, is a child.
        if (preg_match('/\b(\d{1,2})[\s-]*(?:years?|yrs?)[\s-]*old\b/', $text, $m) && (int) $m[1] < 15) {
            $score['pediatrics-child-health'] = ($score['pediatrics-child-health'] ?? 0) + 4;
        }
        if (preg_match('/\b\d+[\s-]*(?:days?|weeks?|months?|hours?|hrs?)[\s-]*old\b/', $text) && ! str_contains($text, 'gravida')) {
            $score['pediatrics-child-health'] = ($score['pediatrics-child-health'] ?? 0) + 4;
        }
        if (str_contains($text, 'gravida') || str_contains($text, 'primigravida') || preg_match('/\bpara\s+[ivx\d]+\b/', $text)) {
            $score['obstetrics-gynecology'] = ($score['obstetrics-gynecology'] ?? 0) + 5;
        }
        // A man is not an obstetric case.
        if (preg_match('/\\b(male|man|boy|gentleman)\\b/', $text) && isset($score['obstetrics-gynecology'])) {
            unset($score['obstetrics-gynecology']);
        }
        arsort($score);

        return array_key_first($score) && reset($score) >= 1.5 ? array_key_first($score) : array_key_first(self::KEYWORDS);
    }
}
