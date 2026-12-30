<?php

namespace Tests\Feature;

use App\Mail\VerificationCodeMail;
use App\Models\Department;
use App\Models\Paper;
use App\Models\Plan;
use App\Models\Question;
use App\Models\Setting;
use App\Models\User;
use App\Services\ContentAccess;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Guests get the first few free questions, free accounts the category's free set,
 * and only full access opens the rest. Checked on the server, endpoint by endpoint.
 */
class AccessRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
        Setting::put('guest_question_count', 4);
        Setting::put('free_question_count', 7);
    }

    private function access(): ContentAccess
    {
        return app(ContentAccess::class);
    }

    private function freeIds(): Collection
    {
        return $this->access()->freeSet('medical');
    }

    private function paidIds(): Collection
    {
        return Question::query()->published()->whereNotIn('id', $this->freeIds())->pluck('id');
    }

    /** @return array<int, int> question ids in the session */
    private function sessionIds(int $sessionId): array
    {
        return DB::table('quiz_answers')->where('quiz_session_id', $sessionId)->pluck('question_id')->map(fn ($id) => (int) $id)->all();
    }

    private function answered(User $user, iterable $ids): void
    {
        foreach ($ids as $id) {
            DB::table('user_question_stats')->insert(['user_id' => $user->id, 'question_id' => $id, 'attempts' => 1, 'correct_count' => 1, 'last_correct' => true, 'last_answered_at' => now()]);
        }
    }

    public function test_the_sets_follow_the_admin_counts(): void
    {
        $this->assertCount(7, $this->freeIds());
        $this->assertSame($this->freeIds()->take(4)->values()->all(), $this->access()->guestSet('medical')->all());
        $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('guest_free_questions', 4)->assertJsonPath('free_account_questions', 7);
    }

    public function test_guest_gets_only_the_guest_questions_on_every_endpoint(): void
    {
        $token = $this->postJson('/api/v1/auth/guest', ['device_id' => 'phone-1'])->assertOk()->json('token');
        $this->withToken($token);
        $guestSet = $this->access()->guestSet('medical')->all();

        // Quiz builder: asks for 40, gets the 4 guest questions.
        $id = $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 40])->assertCreated()->json('session.id');
        $this->assertEqualsCanonicalizing($guestSet, $this->sessionIds($id));

        // Past paper: only the paper's guest questions.
        $paper = Paper::query()->first();
        $pid = $this->postJson('/api/v1/quiz-sessions', ['source' => 'paper', 'paper_id' => $paper->id])->assertSuccessful()->json('session.id');
        $this->assertEmpty(array_diff($this->sessionIds($pid), $guestSet));

        // Asking for paid or free-account questions by id.
        $this->postJson('/api/v1/quiz-sessions', ['source' => 'questions', 'question_ids' => $this->paidIds()->take(3)->all()])->assertStatus(402);
        $this->postJson('/api/v1/quiz-sessions', ['source' => 'questions', 'question_ids' => [$this->freeIds()->last()]])->assertStatus(402);

        // Guests get no offline packs at all.
        $dept = Department::query()->where('short_name', 'Internal Med')->first();
        $this->getJson("/api/v1/offline/packs/{$dept->id}")->assertForbidden();

        // After all of them are answered, a new session needs an account.
        $this->answered(User::query()->where('is_guest', true)->first(), $guestSet);
        $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 10])->assertStatus(402);
    }

    public function test_free_account_gets_only_the_free_set(): void
    {
        $user = $this->student();
        $id = $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 60])->assertCreated()->json('session.id');
        $this->assertEqualsCanonicalizing($this->freeIds()->all(), $this->sessionIds($id));
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('access.tier', 'free')->assertJsonPath('access.free_total', 7)->assertJsonPath('access.free_left', 7);

        $this->answered($user, $this->freeIds()->take(2));
        $this->getJson('/api/v1/me')->assertJsonPath('access.free_left', 5);
    }

    public function test_paid_questions_are_blocked_for_free_accounts(): void
    {
        $this->student();
        $paid = $this->paidIds();

        $this->postJson('/api/v1/quiz-sessions', ['source' => 'questions', 'question_ids' => $paid->take(5)->all()])->assertStatus(402);
        $premiumPaper = Paper::query()->first();
        $premiumPaper->update(['is_premium' => true]);
        $this->postJson('/api/v1/quiz-sessions', ['source' => 'paper', 'paper_id' => $premiumPaper->id])->assertStatus(402);

        $dept = Department::query()->where('short_name', 'Internal Med')->first();
        $pack = $this->getJson("/api/v1/offline/packs/{$dept->id}")->assertOk();
        $this->assertEmpty(array_intersect(collect($pack->json('questions'))->pluck('id')->all(), $paid->all()));
    }

    public function test_access_ends_on_the_end_date(): void
    {
        $user = $this->student();
        $plan = Plan::query()->where('slug', 'semester')->first();
        $sub = app(SubscriptionService::class)->grant($user, $plan, 'admin', days: 3);

        $this->getJson('/api/v1/me')->assertJsonPath('access.tier', 'full')->assertJsonPath('premium.active', true);
        $id = $this->postJson('/api/v1/quiz-sessions', ['source' => 'questions', 'question_ids' => $this->paidIds()->take(3)->all()])->assertCreated()->json('session.id');

        $this->travelTo($sub->ends_at->copy()->addMinute());
        $this->getJson('/api/v1/me')->assertJsonPath('access.tier', 'free')->assertJsonPath('premium.active', false);
        // The session started with full access can't be read or answered any more.
        $this->getJson("/api/v1/quiz-sessions/{$id}")->assertStatus(402);
        $this->postJson("/api/v1/quiz-sessions/{$id}/answers", ['question_id' => $this->sessionIds($id)[0], 'option' => 'A'])->assertStatus(402);
        $this->postJson('/api/v1/quiz-sessions', ['source' => 'questions', 'question_ids' => $this->paidIds()->take(3)->all()])->assertStatus(402);
    }

    public function test_guest_progress_is_kept_after_signing_up(): void
    {
        Mail::fake();
        $guest = $this->postJson('/api/v1/auth/guest', ['device_id' => 'phone-2'])->assertOk();
        $token = $guest->json('token');

        $id = $this->withToken($token)->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 10])->json('session.id');
        foreach (array_slice($this->sessionIds($id), 0, 3) as $qid) {
            $this->withToken($token)->postJson("/api/v1/quiz-sessions/{$id}/answers", ['question_id' => $qid, 'option' => 'A'])->assertOk();
        }
        $this->withToken($token)->postJson("/api/v1/quiz-sessions/{$id}/finish")->assertOk();

        $this->postJson('/api/v1/auth/email/register', ['name' => 'Abebe Kebede', 'email' => 'abebe@example.com', 'password' => 'secret123'])->assertOk();
        $code = null;
        Mail::assertSent(VerificationCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $res = $this->withToken($token)->postJson('/api/v1/auth/email/verify', ['email' => 'abebe@example.com', 'code' => $code, 'device_id' => 'phone-2'])->assertOk();

        $this->assertSame($guest->json('user.id'), $res->json('user.id'));
        $this->assertFalse($res->json('user.is_guest'));
        $this->assertSame('free', $res->json('user.access.tier'));
        $this->assertSame(7 - 3, $res->json('user.access.free_left'));      // the 3 answers count
        $this->assertSame(1, DB::table('quiz_sessions')->where('user_id', $res->json('user.id'))->where('status', 'completed')->count());
    }
}
