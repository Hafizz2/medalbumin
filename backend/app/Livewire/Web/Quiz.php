<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\QuizController;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Question player, in three states:
 *  - practice: each pick shows right (green) or wrong (red) and the explanation;
 *  - mock exam (mode "timed"): countdown, flags, answers can change, nothing revealed until submit;
 *  - review: after finishing, walk through every question with the answers.
 */
#[Layout('components.layouts.webapp')]
class Quiz extends Component
{
    public int $sessionId;
    public int $index = 0;
    /** Answers revealed this visit, by question id (practice mode). */
    public array $revealed = [];
    public ?array $result = null;
    public bool $review = false;
    public ?string $error = null;
    public int $shownAt = 0;

    public function mount(int $session): void
    {
        $this->sessionId = $session;
        $payload = $this->payload();
        if ($payload['session']['status'] !== 'in_progress') {
            $this->result = ApiBridge::call(QuizController::class, 'result', args: ['session' => $session])['result'] ?? null;
        } else {
            // Continue at the first question not answered yet.
            $first = collect($payload['questions'])->search(fn ($q) => ! $q['answered']);
            $this->index = $first === false ? 0 : (int) $first;
        }
        $this->shownAt = (int) (microtime(true) * 1000);
    }

    private function payload(): array
    {
        return ApiBridge::call(QuizController::class, 'show', args: ['session' => $this->sessionId]);
    }

    /** Sends one answer. $flagged keeps the flag as it is unless given. */
    private function send(int $questionId, ?string $option, ?bool $flagged = null): ?array
    {
        $row = collect($this->payload()['questions'])->first(fn ($q) => $q['question']['id'] === $questionId);
        $res = ApiBridge::attempt(QuizController::class, 'answer', [
            'question_id' => $questionId,
            'option' => $option,
            'flagged' => $flagged ?? (bool) ($row['is_flagged'] ?? false),
            'time_ms' => max(0, (int) (microtime(true) * 1000) - $this->shownAt),
        ], ['session' => $this->sessionId], 'POST');
        if (! $res['ok']) {
            $this->error = $res['message'];
            if (str_contains((string) $res['message'], 'Time is up')) {
                $this->result = ApiBridge::call(QuizController::class, 'result', args: ['session' => $this->sessionId])['result'] ?? null;
            }

            return null;
        }
        $this->error = null;

        return $res['data'];
    }

    public function choose(int $questionId, string $option): void
    {
        if ($this->result) {
            return;
        }
        $data = $this->send($questionId, $option);
        if ($data && isset($data['question'])) {
            // Practice: the verdict and explanation come back straight away.
            // Keep the student's pick: the revealed question from the server doesn't carry it,
            // and without it the wrong answer can't be shown in red.
            $this->revealed[$questionId] = array_merge($data['question'], ['selected' => $option, 'is_correct' => $data['is_correct'] ?? null]);
        }
    }

    /** Mock exam: mark a question to come back to. */
    public function toggleFlag(int $questionId): void
    {
        $row = collect($this->payload()['questions'])->first(fn ($q) => $q['question']['id'] === $questionId);
        if ($row) {
            $this->send($questionId, $row['question']['selected'] ?? null, ! $row['is_flagged']);
        }
    }

    public function go(int $index): void
    {
        $this->index = max(0, $index);
        $this->error = null;
        $this->shownAt = (int) (microtime(true) * 1000);
    }

    public function finish(): void
    {
        $res = ApiBridge::attempt(QuizController::class, 'finish', args: ['session' => $this->sessionId], verb: 'POST');
        $res['ok'] ? $this->result = $res['data']['result'] : $this->error = $res['message'];
    }

    /** Mock exam "Save and leave": the timer stops; the student continues later as a mock or in study mode. */
    public function saveAndLeave(): void
    {
        ApiBridge::attempt(QuizController::class, 'pause', args: ['session' => $this->sessionId], verb: 'POST');
        $this->redirectRoute('webapp.home', navigate: true);
    }

    /** Called by the countdown when it reaches zero. The server also stops answers after the deadline. */
    public function timeUp(): void
    {
        if (! $this->result) {
            $this->finish();
        }
    }

    public function startReview(): void
    {
        $this->review = true;
        $this->index = 0;
    }

    public function backToResult(): void
    {
        $this->review = false;
    }

    public function render()
    {
        $payload = $this->payload();
        $count = count($payload['questions']);
        $this->index = min($this->index, max(0, $count - 1));
        $row = $payload['questions'][$this->index] ?? null;
        $question = $row ? ($this->revealed[$row['question']['id']] ?? $row['question']) : null;
        $session = $payload['session'];

        return view('livewire.web.quiz', [
            'session' => $session,
            'row' => $row,
            'question' => $question,
            'count' => $count,
            'questions' => $payload['questions'],
            'mock' => $session['mode'] === 'timed',
            'live' => $session['status'] === 'in_progress' && ! $this->result,
            'canReview' => collect($payload['questions'])->contains(fn ($q) => isset($q['question']['correct_option'])),
        ])->title($session['title'] ?? 'Quiz');
    }
}
