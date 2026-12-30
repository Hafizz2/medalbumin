<?php

namespace App\Livewire\Web\Concerns;

use App\Http\Controllers\Api\V1\QuizController;
use App\Services\QuizService;
use App\Web\ApiBridge;

/**
 * "How do you want to take it?" before a quiz starts:
 *  - practice: answer one at a time, see right/wrong and the explanation straight away;
 *  - timed (mock exam): a countdown like the real exam, answers and score at the end.
 * The server still checks access and limits for whatever is started.
 */
trait StartsQuiz
{
    /** The quiz waiting for a choice: ['body' => start request, 'title' => …, 'count' => …, 'minutes' => …]. */
    public ?array $pendingQuiz = null;

    protected function askMode(array $body, string $title, int $count, ?int $minutes = null): void
    {
        $this->pendingQuiz = [
            'body' => $body,
            'title' => $title,
            'count' => $count,
            'minutes' => $minutes ?: max(1, (int) ceil($count * app(QuizService::class)->secondsPerQuestion() / 60)),
        ];
        $this->error = null;
    }

    public function startQuiz(string $mode): void
    {
        if (! $this->pendingQuiz) {
            return;
        }
        $body = $this->pendingQuiz['body'] + ['mode' => $mode === 'timed' ? 'timed' : 'practice'];
        $this->pendingQuiz = null;
        $res = ApiBridge::attempt(QuizController::class, 'start', $body, verb: 'POST');
        $res['ok']
            ? $this->redirectRoute('webapp.quiz', ['session' => $res['data']['session']['id']], navigate: true)
            : $this->error = $res['message'];
    }

    public function cancelQuiz(): void
    {
        $this->pendingQuiz = null;
    }
}
