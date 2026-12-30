<?php

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\Question;
use App\Services\ContentAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Leaving a mock exam: save it (timer stops), come back as a mock or carry it over into study mode. */
class MockExamResumeTest extends TestCase
{
    use RefreshDatabase;

    private Paper $paper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
        $this->student();
        $this->paper = Paper::query()->create(['category' => 'exit', 'name' => 'National Exit Exam', 'year' => 2024, 'is_premium' => false, 'status' => 'published', 'time_limit_minutes' => 30]);
        $ids = app(ContentAccess::class)->freeSet('medical')->take(5);
        Question::query()->whereIn('id', $ids)->update(['paper_id' => $this->paper->id]);
    }

    private function start(string $mode)
    {
        return $this->postJson('/api/v1/quiz-sessions', ['source' => 'paper', 'paper_id' => $this->paper->id, 'mode' => $mode]);
    }

    public function test_mock_left_and_reopened_in_study_mode_becomes_study_mode_with_answers_kept(): void
    {
        $mock = $this->start('timed')->assertCreated()->assertJsonPath('session.mode', 'timed')->assertJsonPath('session.can_pause', true);
        $sid = $mock->json('session.id');
        $q = $mock->json('questions.0.question');
        $this->postJson("/api/v1/quiz-sessions/{$sid}/answers", ['question_id' => $q['id'], 'option' => $q['options'][0]['key'], 'time_ms' => 3000])->assertOk();
        $this->postJson("/api/v1/quiz-sessions/{$sid}/pause")->assertOk()->assertJsonPath('session.paused', true);

        $study = $this->start('practice')->assertOk();
        $study->assertJsonPath('session.id', $sid)
            ->assertJsonPath('session.mode', 'practice')
            ->assertJsonPath('session.started_as', 'timed')
            ->assertJsonPath('session.deadline', null)
            ->assertJsonPath('session.answered_count', 1);
        // The answer given in the mock now shows its result, as study mode does.
        $this->assertNotNull($study->json('questions.0.question.correct_option'));
        // ...and it counts in the statistics.
        $this->assertDatabaseHas('user_question_stats', ['question_id' => $q['id']]);
    }

    public function test_saved_mock_resumes_as_mock_with_the_time_it_had_left(): void
    {
        $sid = $this->start('timed')->assertCreated()->json('session.id');
        $this->travel(10)->minutes();
        $left = $this->postJson("/api/v1/quiz-sessions/{$sid}/pause")->assertOk()->json('session.seconds_left');
        $this->assertEqualsWithDelta(20 * 60, $left, 5);

        // A day later the timer has not moved.
        $this->travel(1)->days();
        $again = $this->start('timed')->assertOk()->assertJsonPath('session.id', $sid)->assertJsonPath('session.mode', 'timed')->assertJsonPath('session.paused', false);
        $this->assertEqualsWithDelta(20 * 60, $again->json('session.seconds_left'), 5);
        $this->assertTrue(Carbon::parse($again->json('session.deadline'))->isFuture());
    }

    public function test_open_study_session_never_turns_into_a_mock(): void
    {
        $study = $this->start('practice')->assertCreated()->json('session.id');
        $mock = $this->start('timed')->assertCreated();
        $this->assertNotSame($study, $mock->json('session.id'));
        // Study mode still resumes the study session.
        $this->start('practice')->assertOk()->assertJsonPath('session.id', $study);
    }
}
