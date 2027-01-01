<?php

namespace App\Services\Importers;

/**
 * Reads question files that don't follow the question-review export (see ExamFileParser):
 *
 *  - starts:  "Q12" · "Question 12" · "Question 12. stem…" · "12. stem…" (numbers in order)
 *  - choices: "A. …" lines, before the explanation; the right one may carry ✔
 *  - answer:  "Correct answer: C" / "Correct Answer: C — text"; when the choices aren't listed,
 *             they are rebuilt from that line and the "Why the Other Options are Incorrect" list
 *  - explanation: "Explanation" (or "Explanation: text"), "Clinical Analysis",
 *             "Why the Other Options are Incorrect", "Educational Objective"
 *
 * Section headings between questions ("Internal Medicine" + "20 questions · Q2, 8, …") are dropped.
 * Questions that need a figure, table or passage the file doesn't contain are skipped and reported,
 * because students would see a question they can't answer.
 */
class LooseExamLayout
{
    private const OPTION = '/^([A-E])\s*[.)]\s*(.+)$/u';
    private const CHECKS = ['✔', '✓', '✅', '[CORRECT ANSWER]'];

    /** Standard choices of a quantitative-comparison item ("Column A … Column B …"). */
    public const COLUMN_CHOICES = [
        'A' => 'The quantity in Column A is greater',
        'B' => 'The quantity in Column B is greater',
        'C' => 'The two quantities are equal',
        'D' => 'The relationship cannot be determined from the information given',
    ];

    /** @return array{0: list<array{number:int|null, stem:string, options:array<string,string>, correct:string, explanation:string}>, 1: list<string>} */
    public function parse(array $lines): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $line));
            if ($line === '') {
                continue;
            }
            // "20 questions · Q2, 8, 9" under a section title: drop both.
            if (preg_match('/^\d+\s+questions?\b/i', $line)) {
                array_pop($clean);

                continue;
            }
            $clean[] = $line;
        }

        $explicit = (bool) preg_grep('/^(Q\d{1,3}|Question\s+\d{1,3}\b.*)$/i', $clean);
        $blocks = [];
        $current = null;
        $last = 0;
        foreach ($clean as $line) {
            $start = $this->start($line, $explicit, $last, $current);
            if ($start !== null) {
                $current !== null && $blocks[] = $current;
                [$number, $rest] = $start;
                $last = $number;
                $current = ['number' => $number, 'lines' => $rest !== '' ? [$rest] : []];

                continue;
            }
            if ($current !== null) {
                $current['lines'][] = $line;
            }
        }
        $current !== null && $blocks[] = $current;

        $questions = [];
        $warnings = [];
        foreach ($blocks as $b) {
            [$q, $warning] = $this->block($b['number'], $b['lines']);
            $q !== null ? $questions[] = $q : $warnings[] = $warning;
        }

        return [$questions, $warnings];
    }

    /** [number, rest of the line] when this line starts a question. */
    private function start(string $line, bool $explicit, int $last, ?array $current): ?array
    {
        if (preg_match('/^Q(\d{1,3})$/', $line, $m)) {
            return [(int) $m[1], ''];
        }
        if (preg_match('/^Question\s+(\d{1,3})\s*[.:)]?\s*(.*)$/i', $line, $m)) {
            return [(int) $m[1], trim($m[2])];
        }
        if ($explicit || ! preg_match('/^(\d{1,3})[.)]\s+(\S.*)$/', $line, $m)) {
            return null;
        }
        // "12. …" only counts as a new question right after the previous one, once that one has its
        // choices: numbered lines inside an explanation are left alone.
        $n = (int) $m[1];
        $ready = $current === null ? $n <= 3 : count(preg_grep(self::OPTION, $current['lines'])) >= 2;

        return $ready && $n > $last && $n <= $last + 3 ? [$n, trim($m[2])] : null;
    }

    private function block(int $number, array $lines): array
    {
        $stem = [];
        $options = [];
        $correct = null;
        $i = 0;
        $n = count($lines);
        for (; $i < $n && ! preg_match(self::OPTION, $lines[$i]) && ! $this->isMarker($lines[$i]); $i++) {
            $stem[] = $lines[$i];
        }
        for (; $i < $n && preg_match(self::OPTION, $lines[$i], $m) && $m[1] === chr(65 + count($options)); $i++) {
            [$text, $checked] = $this->option($m[2]);
            $options[$m[1]] = $text;
            $checked && $correct = $m[1];
        }

        $explanation = [];
        $correctText = null;
        for (; $i < $n; $i++) {
            $line = $lines[$i];
            if (preg_match('/^Correct answer\s*:?\s*\(?([A-E])\)?(?:\s*[.)]?\s*[—–-]\s*(.+))?$/iu', $line, $m)) {
                $correct = strtoupper($m[1]);
                $correctText = isset($m[2]) ? $this->option($m[2])[0] : null;
                // The correct choice is often repeated on the next line ("D. Varus deformity").
                if (isset($lines[$i + 1]) && preg_match(self::OPTION, $lines[$i + 1], $o) && $o[1] === $correct) {
                    $correctText = $this->option($o[2])[0];
                    $i++;
                }

                continue;
            }
            if (preg_match('/^You (chose|did not|didn)/i', $line)) {
                continue;
            }
            if (preg_match('/^Explanation\s*:?\s*(.*)$/i', $line, $m)) {
                $m[1] !== '' && $explanation[] = $m[1];

                continue;
            }
            $explanation[] = $line;
        }

        // Choices not listed: rebuild them from the answer line and the "why wrong" list.
        if (count($options) < 2 && $correct) {
            $options = $this->whyRows($explanation)['labels'];
            $correctText !== null && $options[$correct] = $correctText;
            ksort($options);
        }

        $stemText = implode("\n", $stem);
        $label = 'Question '.$number;
        if ($stemText === '' || count($options) < 2 || ! $correct || ! isset($options[$correct]) || array_keys($options) !== array_slice(['A', 'B', 'C', 'D', 'E'], 0, count($options))) {
            return [null, $label.' is missing its stem, choices or answer — skipped.'];
        }

        // Quantitative comparison with bare letters as choices: write the choices out.
        if (array_values($options) === array_slice(['A', 'B', 'C', 'D', 'E'], 0, count($options))) {
            if (count($options) !== 4 || ! preg_match('/\bColumn A\b/i', $stemText)) {
                return [null, $label.' has only letters as choices — skipped.'];
            }
            $options = self::COLUMN_CHOICES;
        }
        if ($reason = $this->needsMissingMaterial($stemText)) {
            return [null, $label.' needs '.$reason.' that is not in the file — skipped.'];
        }

        return [[
            'number' => $number,
            'stem' => $stemText,
            'options' => $options,
            'correct' => $correct,
            'explanation' => $this->explanation($explanation, $options, $correct),
        ], null];
    }

    private function isMarker(string $line): bool
    {
        return (bool) preg_match('/^(Explanation\b|Correct answer\b|Clinical Analysis$)/i', $line);
    }

    /** [text, marked as correct] */
    private function option(string $text): array
    {
        $checked = false;
        foreach (self::CHECKS as $mark) {
            if (str_contains($text, $mark)) {
                $checked = true;
                $text = str_replace($mark, '', $text);
            }
        }

        return [trim(preg_replace('/\s+/u', ' ', str_replace('(your answer)', '', $text))), $checked];
    }

    /** What a stem refers to that a text file can't carry (figure, table, passage), or null. */
    public function needsMissingMaterial(string $stem): ?string
    {
        if (preg_match('/\b(figure|diagram|pie chart|bar chart|bar graph|line graph|the graph|graph below|graph above|table below|table above|following table|shown below|shown above|image below|picture below|illustrated below)\b/i', $stem)) {
            return 'a figure or table';
        }
        if (preg_match('/\b(previous question|preceding question|previous problem|from the previous|in the previous)\b/i', $stem)) {
            return 'the previous question';
        }
        // "(Passage I) The author argues that" — the passage itself is only in its first question.
        if (preg_match('/^\(?Passage\s+[IVX\d]+\)?/i', $stem) && mb_strlen($stem) < 400) {
            return 'its reading passage';
        }

        return null;
    }

    /**
     * The "Why the Other Options are Incorrect" list: labels (choice texts) and reasons per key.
     *
     * @return array{labels: array<string,string>, reasons: array<string,string>, plain: list<string>}
     */
    private function whyRows(array $lines): array
    {
        $from = $this->indexOf($lines, '/^Why the other options/i');
        if ($from === null) {
            return ['labels' => [], 'reasons' => [], 'plain' => []];
        }
        $to = $this->indexOf($lines, '/^(Educational Objective|Key points?)\s*:?$/i', $from) ?? count($lines);
        $labels = [];
        $reasons = [];
        $plain = [];
        $key = null;
        foreach (array_slice($lines, $from + 1, $to - $from - 1) as $line) {
            if (preg_match(self::OPTION, $line, $m)) {
                $key = $m[1];
                $parts = preg_split('/\s+[—–]\s+/u', $m[2], 2);
                $labels[$key] = $this->option($parts[0])[0];
                $reasons[$key] = trim($parts[1] ?? '');

                continue;
            }
            if ($key !== null) {
                $reasons[$key] = trim($reasons[$key].' '.$line);
            } else {
                $plain[] = $line;
            }
        }

        return ['labels' => $labels, 'reasons' => $reasons, 'plain' => $plain];
    }

    private function explanation(array $lines, array $options, string $correct): string
    {
        $lines = array_values(array_filter(array_map(fn ($l) => trim(str_replace('(your answer)', '', $l)), $lines), fn ($l) => $l !== '' && ! preg_match('/^(Clinical Analysis|Explanation)\s*:?$/i', $l)));
        $why = $this->indexOf($lines, '/^Why the other options/i');
        $objective = $this->indexOf($lines, '/^(Educational Objective|Key points?)\s*:?$/i');
        $analysisEnd = min($why ?? PHP_INT_MAX, $objective ?? PHP_INT_MAX, count($lines));

        $out = [];
        $analysis = array_slice($lines, 0, $analysisEnd);
        $analysis && $out[] = implode("\n\n", $analysis);

        if ($why !== null) {
            $rows = $this->whyRows($lines);
            // A "why wrong" entry for the right answer means the list belongs to another question.
            if (! isset($rows['reasons'][$correct])) {
                $items = [];
                foreach ($rows['reasons'] as $k => $reason) {
                    if (isset($options[$k]) && $reason !== '') {
                        $items[] = "{$k}. {$options[$k]}: {$reason}";
                    }
                }
                $items = $items ?: $rows['plain'];
                $items && $out[] = "Why the other options are wrong\n".implode("\n", $items);
            }
        }

        if ($objective !== null) {
            $points = array_map(fn ($p) => '• '.trim(ltrim($p, "•-*# \t")), array_slice($lines, $objective + 1));
            $points = array_values(array_filter($points, fn ($p) => $p !== '•'));
            $points && $out[] = "Key points\n".implode("\n", $points);
        }

        return trim(implode("\n\n", $out));
    }

    private function indexOf(array $lines, string $pattern, int $after = -1): ?int
    {
        foreach ($lines as $i => $line) {
            if ($i > $after && preg_match($pattern, $line)) {
                return $i;
            }
        }

        return null;
    }
}
