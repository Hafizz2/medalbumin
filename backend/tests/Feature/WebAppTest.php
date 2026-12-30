<?php

namespace Tests\Feature;

use App\Livewire\Web;
use App\Models\Department;
use App\Models\Device;
use App\Models\Note;
use App\Models\Paper;
use App\Models\User;
use Database\Seeders\AudienceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class WebAppTest extends TestCase
{
    use RefreshDatabase;

    private function webStudent(array $attrs = []): User
    {
        return User::query()->forceCreate($attrs + [
            'name' => 'Hana Tesfaye', 'email' => 'hana@example.com', 'email_verified_at' => now(), 'password' => Hash::make('secret123'),
        ]);
    }

    public function test_pages_need_a_web_sign_in(): void
    {
        $this->get('/app')->assertRedirect(route('webapp.welcome'));
        $this->get('/app/login')->assertOk()->assertSee('Welcome back');
        $this->get('/app/manifest.webmanifest')->assertOk()->assertJsonPath('start_url', '/app');
    }

    public function test_welcome_screen_lets_a_visitor_try_every_category_without_an_account(): void
    {
        $this->seedContent();
        $this->seed(AudienceSeeder::class);
        $this->get('/app/welcome')->assertOk()
            ->assertSee('Try 10 free questions')->assertSee('Create a free account')->assertSee('Log in')
            ->assertSee('residents, medical students and high school students')
            ->assertDontSee('ETB')->assertDontSee('/pay');

        Livewire::test(Web\Welcome::class)->call('tryFree')->assertRedirect(route('webapp.hub'));
        $guest = auth()->user();
        $this->assertTrue($guest->is_guest);

        // Picking a category opens its Home (free questions start from there), never a quiz straight away.
        Livewire::test(Web\Hub::class)->call('pick', 'medical')->assertRedirect(route('webapp.home'));
        $this->assertSame(0, \App\Models\QuizSession::query()->where('user_id', $guest->id)->count());

        // Every category can be opened by the guest, and the home page renders for each.
        foreach (['resident', 'highschool', 'medical'] as $audience) {
            Livewire::test(Web\Hub::class)->call('pick', $audience);
            $this->get('/app')->assertOk();
        }

        // A signed-in student skips the welcome screen.
        Livewire::test(Web\Welcome::class)->assertRedirect(route('webapp.home'));
    }

    public function test_sign_in_takes_the_web_slot_and_a_second_computer_must_replace_it(): void
    {
        $user = $this->webStudent();
        Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn')->assertRedirect(route('webapp.hub'));
        $this->assertSame(1, $user->devices()->active()->where('platform', 'web')->count());

        // A phone does not count against the computer slot.
        Device::query()->create(['user_id' => $user->id, 'device_id' => 'phone-1', 'platform' => 'ios']);

        // Another browser (new cookie) is asked to sign the first one out.
        auth()->logout();
        $this->flushSession();
        $this->app['request']->cookies->set(\App\Web\WebSession::COOKIE, 'web-'.str_repeat('b', 24));
        $limited = Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn')->assertNoRedirect();
        $this->assertNotNull($limited->get('limit'));
        $limited->call('replace')->assertRedirect(route('webapp.hub'));
        $this->assertSame(1, $user->devices()->active()->where('platform', 'web')->count());
        $this->assertSame(2, $user->devices()->active()->count());
    }

    public function test_every_page_renders_for_each_category(): void
    {
        $this->seedContent();
        $this->seed(AudienceSeeder::class);
        \App\Models\Announcement::query()->create(['title' => ['en' => 'New paper is live'], 'link' => 'PastPapers', 'action_label' => ['en' => 'Open']]);
        $user = $this->webStudent();
        $device = Device::query()->create(['user_id' => $user->id, 'device_id' => 'web-'.str_repeat('a', 24), 'platform' => 'web']);
        $this->actingAs($user)->withSession(['web_device_id' => $device->id]);

        $this->get('/app')->assertRedirect(route('webapp.hub'));
        $this->get('/app/categories')->assertOk()->assertSee('Residents &amp; specialists', false);

        foreach (['medical' => 'Past questions', 'resident' => 'Departments', 'highschool' => 'Which grade'] as $audience => $text) {
            $user->forceFill(['audience' => $audience])->save();
            $this->get('/app')->assertOk()->assertSee($text)->assertSee('New paper is live');
            $this->get('/app/study')->assertOk();
        }
        $this->get('/app?grade=10')->assertOk()->assertSee('Mathematics');
        $user->forceFill(['audience' => 'medical'])->save();

        $dept = Department::query()->where('audience', 'medical')->whereHas('questions')->first();
        $this->get("/app/departments/{$dept->id}")->assertOk()->assertSee($dept->name);
        $this->get('/app/papers')->assertOk()->assertSee('Mixed clinical practice');
        $this->get('/app/notes')->assertOk()->assertSee('Flashcards');
        // Flashcards, like the phone app: deck list, then a review session that can be rated.
        $this->get('/app/flashcards')->assertOk()->assertSee('Cards from my mistakes');
        $this->get('/app/flashcards?study=1')->assertOk();
        if ($deck = \App\Models\FlashcardDeck::query()->where('cards_count', '>', 0)->first()) {
            \Livewire\Livewire::test(Web\Flashcards::class)->call('start', $deck->id)->assertSet('study', true)->call('rate', 3)->assertSet('reviewed', 1);
        }
        $this->get('/app/progress')->assertOk()->assertSee('By subject');
        $this->get('/app/profile')->assertOk()->assertSee('this computer');
        if ($note = Note::query()->where('status', 'published')->where('visibility', 'all')->first()) {
            $this->get("/app/notes/{$note->id}")->assertOk()->assertSee($note->title);
        }

        // A paper opens in the question player; answering reveals the explanation in practice mode.
        $paper = Paper::query()->first();
        $page = Livewire::test(Web\Papers::class)->call('open', $paper->id)->assertSee('How do you want to take it?')->call('startQuiz', 'practice');
        $sessionId = (int) \App\Models\QuizSession::query()->latest('id')->value('id');
        $page->assertRedirect(route('webapp.quiz', $sessionId));
        $quiz = Livewire::test(Web\Quiz::class, ['session' => $sessionId])->assertOk();
        $first = \App\Models\QuizSession::query()->find($sessionId)->answers()->orderBy('position')->first();
        $quiz->call('choose', $first->question_id, 'A')->assertSet('error', null)->call('finish')->assertSee('Result');
    }

    public function test_mock_exam_is_timed_hides_answers_and_reviews_after_submit(): void
    {
        $this->seedContent();
        $user = $this->webStudent(['audience' => 'medical']);
        app(\App\Services\SubscriptionService::class)->grant($user, null, 'admin', days: 30);
        Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn');

        $paper = Paper::query()->first();
        $page = Livewire::test(Web\Papers::class)->call('open', $paper->id)->assertSee('Mock exam')->call('startQuiz', 'timed');
        $session = \App\Models\QuizSession::query()->latest('id')->first();
        $this->assertSame('timed', $session->mode);
        $this->assertNotNull($session->time_limit_seconds);
        $page->assertRedirect(route('webapp.quiz', $session->id));

        $first = $session->answers()->orderBy('position')->first();
        $quiz = Livewire::test(Web\Quiz::class, ['session' => $session->id])
            ->assertSee('Mock exam')->assertSee('role="timer"', false)->assertSee('Flag')
            ->call('choose', $first->question_id, 'A')->assertDontSee('Explanation')
            ->call('choose', $first->question_id, 'B')          // answers can change until submit
            ->call('toggleFlag', $first->question_id);
        $this->assertSame('B', $first->fresh()->selected_option);
        $this->assertTrue((bool) $first->fresh()->is_flagged);

        $quiz->call('finish')->assertSee('Result')->assertSee('Review answers')
            ->call('startReview')->assertSee('Answer is')->assertSee('Right');
    }

    public function test_wrong_pick_shows_red_and_the_right_answer_green(): void
    {
        $this->seedContent();
        $this->webStudent(['audience' => 'medical']);
        Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn');
        $q = app(\App\Services\ContentAccess::class)->freeSet('medical')->first();
        $question = \App\Models\Question::query()->find($q);
        $res = \App\Web\ApiBridge::call(\App\Http\Controllers\Api\V1\QuizController::class, 'start', ['source' => 'questions', 'question_ids' => [$q]], verb: 'POST');
        $wrong = collect(['A', 'B', 'C', 'D'])->first(fn ($k) => $k !== $question->correct_option);

        Livewire::test(Web\Quiz::class, ['session' => $res['session']['id']])->call('choose', $q, $wrong)
            ->assertSee('border-wrong bg-wrong-bg', false)->assertSee('border-teal bg-teal-soft', false)->assertSee('Not quite');
    }

    public function test_note_offers_practice_or_mock_for_its_questions(): void
    {
        $this->seedContent();
        $this->webStudent(['audience' => 'medical']);
        Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn');
        $question = \App\Models\Question::query()->published()->whereNotNull('subcategory_id')->firstOrFail();
        $note = \App\Models\Note::query()->create(['title' => 'Heart failure basics', 'body' => '<p>Read me</p>', 'department_id' => $question->department_id, 'subcategory_id' => $question->subcategory_id, 'status' => 'published']);

        Livewire::test(Web\Note::class, ['note' => $note])->assertSee('Read me')->assertSee('questions')
            ->call('practise', $question->subcategory_id, 'Topic', 5)->assertSee('How do you want to take it?')
            ->call('startQuiz', 'timed')->assertRedirect();
    }

    public function test_signing_in_on_another_computer_signs_this_one_out(): void
    {
        $user = $this->webStudent(['audience' => 'medical']);
        $device = Device::query()->create(['user_id' => $user->id, 'device_id' => 'web-'.str_repeat('c', 24), 'platform' => 'web', 'revoked_at' => now()]);
        $this->actingAs($user)->withSession(['web_device_id' => $device->id])
            ->get('/app')->assertRedirect(route('webapp.login'));
        $this->assertGuest();
    }
}
