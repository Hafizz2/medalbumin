<?php

namespace Tests\Feature;

use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_done_counts_each_question_once_and_never_exceeds_the_bank(): void
    {
        $this->seedContent();
        $user = $this->student(['audience' => 'medical']);
        $ids = Question::query()->published()->limit(3)->pluck('id');
        foreach ($ids as $id) {
            // Answered three times each: 9 attempts, 3 different questions.
            DB::table('user_question_stats')->insert(['user_id' => $user->id, 'question_id' => $id, 'attempts' => 3, 'correct_count' => 2, 'last_correct' => true, 'last_answered_at' => now()]);
        }

        $stats = $this->getJson('/api/v1/home')->assertOk()->json('stats');

        $this->assertSame(9, $stats['answered']);   // kept for older app versions
        $this->assertSame(3, $stats['done']);
        $this->assertLessThanOrEqual($stats['bank'], $stats['done']);
    }
}
