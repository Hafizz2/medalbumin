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
     * @param  array{status?:string, free?:int, department?:string|null}  $options
     * @return array{created:int, skipped:int, warnings:list<string>, departments:array<string,int>}
     */
    public function import(string $path, Paper $paper, User|null $author, array $options = [], ?string $extension = null): array
    {
        $status = $options['status'] ?? 'published';
        $free = (int) ($options['free'] ?? 0);
        $parsed = $this->parser->parse($path, $extension);

        $depts = Department::query()->where('audience', $paper->audience ?: 'medical')->get()->keyBy('slug');
        if ($depts->isEmpty()) {
            throw new RuntimeException('No departments for this paper’s audience. Run the seeders first.');
        }
        $fixed = ($options['department'] ?? null) ? $depts->get($options['department']) : null;
        if (($options['department'] ?? null) && ! $fixed) {
            throw new RuntimeException('Unknown department “'.$options['department'].'”.');
        }

        $created = 0;
        $skipped = 0;
        $byDept = [];
        $position = (int) $paper->questions()->max('paper_position');

        DB::transaction(function () use ($parsed, $paper, $author, $status, $free, $depts, $fixed, &$created, &$skipped, &$byDept, &$position) {
            foreach ($parsed['questions'] as $q) {
                $hash = ExamFileParser::hash($q['stem'], $q['options']);
                if (Question::query()->withTrashed()->where('import_hash', $hash)->exists()) {
                    $skipped++;

                    continue;
                }
                $dept = $fixed ?? $depts->get($this->guessDepartment($q['stem'], $q['explanation'])) ?? $depts->first();
                $byDept[$dept->slug] = ($byDept[$dept->slug] ?? 0) + 1;

                $question = Question::query()->create([
                    'import_hash' => $hash,
                    'department_id' => $dept->id,
                    'paper_id' => $paper->id,
                    'paper_position' => ++$position,
                    'exam_year' => $paper->year,
                    'difficulty' => 'moderate',
                    'stem' => ['en' => $q['stem']],
                    'explanation' => $q['explanation'] !== '' ? ['en' => $q['explanation']] : null,
                    'correct_option' => $q['correct'],
                    'status' => $status,
                    'is_free' => $position <= $free,
                    'author_id' => $author?->id,
                    'updated_by' => $author?->id,
                    'published_at' => $status === 'published' ? now() : null,
                ]);
                foreach ($q['options'] as $key => $text) {
                    $question->options()->create(['key' => $key, 'text' => ['en' => $text]]);
                }
                $created++;
            }
        });

        return ['created' => $created, 'skipped' => $skipped, 'warnings' => $parsed['warnings'], 'departments' => $byDept];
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
