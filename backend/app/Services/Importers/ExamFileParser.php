<?php

namespace App\Services\Importers;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Reads past-exam files exported from the question-review tool, in either layout:
 *
 *  1. Text (.txt):  "QUESTION 12" · stem · "Choices:" · "A. … [CORRECT ANSWER]" · "Explanation:" · …
 *  2. Word (.docx): stem · "Explanation" · "Correct answer: C" · "You chose …" · options · …
 *
 * Both carry the same explanation sections (Clinical Analysis, Why the Other Options are
 * Incorrect, Educational Objective), which are rebuilt into tidy plain text. The student's own
 * answer markers ("(your answer)", "You chose") are dropped. Questions repeated in the file are
 * kept once; questions with no answer choices are skipped and reported.
 *
 * @phpstan-type Parsed array{number:int|null, stem:string, options:array<string,string>, correct:string, explanation:string}
 */
class ExamFileParser
{
    /** @return array{questions: list<array{number:int|null, stem:string, options:array<string,string>, correct:string, explanation:string}>, warnings: list<string>} */
    public function parse(string $path, ?string $extension = null): array
    {
        $extension = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));
        $lines = $extension === 'docx' ? $this->docxLines($path) : $this->textLines((string) file_get_contents($path));

        $joined = implode("\n", $lines);
        [$questions, $warnings] = preg_match('/^QUESTION\s+\d+\s*$/m', $joined)
            ? $this->parseTextLayout($lines)
            : $this->parseWordLayout($lines);
        // Files from other tools (numbered "1." / "Q1" / "Question 1" blocks, choices before or after the
        // explanation, ✔ marks, "Correct Answer: B — …"). Only when the layouts above find nothing, so
        // papers already imported keep exactly the same questions (and fingerprints).
        if (! $questions) {
            [$questions, $warnings] = (new LooseExamLayout)->parse($lines);
        }

        // Same question twice in one file (the exports repeat some): keep the first.
        $seen = [];
        $unique = [];
        foreach ($questions as $q) {
            $key = self::hash($q['stem'], $q['options']);
            if (isset($seen[$key])) {
                $warnings[] = 'Question '.($q['number'] ?? '?').' repeats question '.($seen[$key] ?? '?').' — kept once.';

                continue;
            }
            $seen[$key] = $q['number'];
            $unique[] = $q;
        }

        return ['questions' => $unique, 'warnings' => $warnings];
    }

    /** Fingerprint used to recognise a question again (in the file and in the database). */
    public static function hash(string $stem, array $options): string
    {
        $norm = fn (string $s) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s));

        return hash('sha256', $norm($stem).'|'.implode('|', array_map($norm, array_values($options))));
    }

    // ---------------------------------------------------------------- reading

    /** @return list<string> */
    private function textLines(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);

        return array_map(fn ($l) => rtrim($l), explode("\n", $text));
    }

    /** One line per Word paragraph. @return list<string> */
    private function docxLines(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This .docx file could not be opened.');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('This .docx file has no document body.');
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $lines = [];
        foreach ($xp->query('//w:body//w:p') as $p) {
            $text = '';
            foreach ($xp->query('.//w:t|.//w:tab|.//w:br', $p) as $node) {
                $text .= match ($node->localName) {
                    't' => $node->textContent,
                    'tab' => ' ',
                    default => "\n",
                };
            }
            foreach (explode("\n", str_replace("\u{00A0}", ' ', $text)) as $l) {
                $lines[] = rtrim($l);
            }
        }

        return $lines;
    }

    // ---------------------------------------------------------------- layout 1: text

    private function parseTextLayout(array $lines): array
    {
        $questions = [];
        $warnings = [];
        $blocks = [];
        $current = null;
        foreach ($lines as $line) {
            if (preg_match('/^QUESTION\s+(\d+)\s*$/', trim($line), $m)) {
                $current !== null && $blocks[] = $current;
                $current = ['number' => (int) $m[1], 'lines' => []];

                continue;
            }
            if ($current !== null && ! preg_match('/^-{10,}$/', trim($line))) {
                $current['lines'][] = $line;
            }
        }
        $current !== null && $blocks[] = $current;

        foreach ($blocks as $b) {
            $l = array_map('trim', $b['lines']);
            $ci = array_search('Choices:', $l, true);
            $ei = array_search('Explanation:', $l, true);
            if ($ci === false || $ei === false || $ei < $ci) {
                $warnings[] = 'Question '.$b['number'].' has no answer choices — skipped.';

                continue;
            }
            $stem = $this->joinParagraphs(array_slice($l, 0, $ci));
            $options = [];
            $correct = null;
            foreach (array_slice($l, $ci + 1, $ei - $ci - 1) as $opt) {
                if (preg_match('/^([A-E])\.\s+(.*)$/', $opt, $m)) {
                    $text = $m[2];
                    if (str_contains($text, '[CORRECT ANSWER]')) {
                        $correct = $m[1];
                    }
                    $options[$m[1]] = $this->cleanOption($text);
                }
            }
            if (count($options) < 2 || ! $correct) {
                $warnings[] = 'Question '.$b['number'].' has no marked correct answer — skipped.';

                continue;
            }

            [$explanationLines, $orphans] = $this->splitTrailingQuestion(array_slice($l, $ei + 1));
            foreach ($orphans as $orphan) {
                $warnings[] = 'Question '.$orphan.' has no answer choices — skipped.';
            }

            $questions[] = [
                'number' => $b['number'],
                'stem' => $stem,
                'options' => $options,
                'correct' => $correct,
                'explanation' => $this->buildExplanation($explanationLines, $options, $correct, labelled: false),
            ];
        }

        return [$questions, $warnings];
    }

    /**
     * A question with no choices can be glued onto the end of the previous block
     * ("16 A 20 year old male…" right after the bullets). Cut it off and report its number.
     */
    private function splitTrailingQuestion(array $lines): array
    {
        $objective = array_search('Educational Objective', $lines, true);
        if ($objective === false) {
            return [$lines, []];
        }
        $i = $objective + 1;
        $n = count($lines);
        while ($i < $n) {
            if ($lines[$i] === '•' || $lines[$i] === '') {
                $i++;

                continue;
            }
            if (preg_match('/^(\d{1,3})\s+[A-Z]/', $lines[$i], $m) && ($lines[$i - 1] ?? '') !== '•') {
                return [array_slice($lines, 0, $i), [(int) $m[1]]];
            }
            $i++;
        }

        return [$lines, []];
    }

    // ---------------------------------------------------------------- layout 2: Word

    private function parseWordLayout(array $lines): array
    {
        $l = array_map('trim', $lines);
        $questions = [];
        $warnings = [];
        $explanationAt = array_keys(array_filter($l, fn ($x) => $x === 'Explanation'));
        $prevEnd = 0;

        foreach ($explanationAt as $k => $at) {
            $next = $explanationAt[$k + 1] ?? count($l);
            $stemLines = $this->wordStem(array_slice($l, $prevEnd, $at - $prevEnd));
            $body = array_slice($l, $at + 1, $next - $at - 1);
            $number = isset($stemLines[0]) && preg_match('/^(\d{1,3})\.\s/', $stemLines[0], $m) ? (int) $m[1] : $k + 1;
            if ($stemLines) {
                $stemLines[0] = preg_replace('/^\d{1,3}\.\s+/', '', $stemLines[0]);
            }

            // Where this question's explanation ends and the next stem begins.
            $objective = array_search('Educational Objective', $body, true);
            $bodyEnd = count($body);
            if ($objective !== false) {
                $i = $objective + 1;
                while ($i < count($body) && ($body[$i] === '•' || $body[$i] === '' || ($body[$i - 1] ?? '') === '•')) {
                    $i++;
                }
                $bodyEnd = $i;
            }
            $prevEnd = $at + 1 + $bodyEnd;
            $body = array_slice($body, 0, $bodyEnd);

            $correct = null;
            $options = [];
            $i = 0;
            for (; $i < count($body); $i++) {
                $line = $body[$i];
                if (preg_match('/^Correct answer:\s*([A-E])/i', $line, $m)) {
                    $correct = strtoupper($m[1]);

                    continue;
                }
                if ($line === '' || preg_match('/^You (chose|did not|didn)/i', $line)) {
                    continue;
                }
                // Options come once with a single space ("A. text"), then the correct one is repeated.
                if (preg_match('/^([A-E])\.\s(.*)$/', $line, $m) && ! isset($options[$m[1]]) && $m[1] === chr(65 + count($options))) {
                    $options[$m[1]] = $this->cleanOption($m[2]);

                    continue;
                }
                break;
            }
            // Skip the repeated correct option line.
            if (isset($body[$i]) && preg_match('/^[A-E]\.\s+/', $body[$i])) {
                $i++;
            }

            $stem = $this->joinParagraphs($stemLines);
            if ($stem === '' || count($options) < 2 || ! $correct || ! isset($options[$correct])) {
                $warnings[] = 'Question '.$number.' is missing its stem, choices or answer — skipped.';

                continue;
            }

            $questions[] = [
                'number' => $number,
                'stem' => $stem,
                'options' => $options,
                'correct' => $correct,
                'explanation' => $this->buildExplanation(array_slice($body, $i), $options, $correct, labelled: true),
            ];
        }

        return [$questions, $warnings];
    }

    /**
     * The lines before "Explanation". The export puts an unnumbered copy of the stem first and the
     * numbered one after it; keep the numbered copy (or everything, if there is none).
     */
    private function wordStem(array $lines): array
    {
        $lines = array_values(array_filter($lines, fn ($x) => $x !== '' && ! preg_match('/^\d{4} Exam Part \d+$/i', $x)));
        $numbered = null;
        foreach ($lines as $i => $line) {
            if (preg_match('/^\d{1,3}\.\s+\S/', $line)) {
                $numbered = $i;
            }
        }
        if ($numbered !== null) {
            return array_slice($lines, $numbered);
        }
        // No numbered copy: drop an exact repeat of the first half.
        $half = intdiv(count($lines), 2);
        if ($half && array_slice($lines, 0, $half) === array_slice($lines, $half)) {
            return array_slice($lines, 0, $half);
        }

        return $lines;
    }

    // ---------------------------------------------------------------- explanation

    private function buildExplanation(array $lines, array $options, string $correct, bool $labelled): string
    {
        $lines = array_values(array_map(fn ($x) => trim(str_replace('(your answer)', '', $x)), $lines));
        $why = array_search('Why the Other Options are Incorrect', $lines, true);
        $obj = array_search('Educational Objective', $lines, true);
        $end = count($lines);

        $analysisEnd = $why !== false ? $why : ($obj !== false ? $obj : $end);
        $analysis = array_filter(array_slice($lines, 0, $analysisEnd), fn ($x) => $x !== '' && $x !== 'Clinical Analysis');

        $out = [];
        if ($analysis) {
            $out[] = implode("\n\n", $analysis);
        }

        if ($why !== false) {
            $whyLines = array_values(array_filter(array_slice($lines, $why + 1, ($obj !== false ? $obj : $end) - $why - 1), fn ($x) => $x !== ''));
            $wrong = array_values(array_filter(array_keys($options), fn ($k) => $k !== $correct));
            $rows = [];
            if ($labelled) {
                $key = null;
                foreach ($whyLines as $line) {
                    if (preg_match('/^([A-E])\.\s+/', $line, $m) && isset($options[$m[1]])) {
                        $key = $m[1];
                        $rows[$key] = '';

                        continue;
                    }
                    if ($key !== null) {
                        $rows[$key] = trim($rows[$key].' '.$line);
                    }
                }
            } elseif (count($whyLines) === count($wrong)) {
                $rows = array_combine($wrong, $whyLines);
            }
            if ($rows) {
                $out[] = "Why the other options are wrong\n".implode("\n", array_map(fn ($k, $reason) => "{$k}. {$options[$k]}: {$reason}", array_keys($rows), $rows));
            } elseif ($whyLines) {
                $out[] = "Why the other options are wrong\n".implode("\n", $whyLines);
            }
        }

        if ($obj !== false) {
            $points = array_values(array_filter(array_slice($lines, $obj + 1), fn ($x) => $x !== '' && $x !== '•'));
            if ($points) {
                $out[] = "Key points\n".implode("\n", array_map(fn ($p) => '• '.ltrim($p, '• '), $points));
            }
        }

        return trim(implode("\n\n", $out));
    }

    private function cleanOption(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace(['[CORRECT ANSWER]', '(your answer)'], '', $text)));
    }

    private function joinParagraphs(array $lines): string
    {
        $lines = array_values(array_filter(array_map('trim', $lines), fn ($x) => $x !== ''));

        return implode("\n", $lines);
    }
}
