<?php

namespace Tests\Feature;

use App\Livewire\Web;
use App\Mail\VerificationCodeMail;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Errors reported from production on 2026-12-31. */
class ProductionErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_email_renders_in_html_and_plain_text(): void
    {
        foreach (['verify', 'reset', 'delete'] as $purpose) {
            $mail = new VerificationCodeMail('482913', $purpose, 10, 'Hana');
            $this->assertStringContainsString('482913', $mail->render());
            // Markdown mail also builds a text part: it needs text/code.blade.php.
            $mail->assertSeeInText('482913');
        }
    }

    public function test_builder_with_only_subcategories_starts_a_session(): void
    {
        $this->seedContent();
        $user = $this->student();
        app(\App\Services\SubscriptionService::class)->grant($user, null, 'admin', days: 30);
        $sub = Question::query()->published()->whereNotNull('subcategory_id')->value('subcategory_id');

        $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 5, 'mode' => 'practice', 'subcategory_ids' => [$sub]])
            ->assertCreated();
    }

    public function test_opening_a_finished_session_in_the_web_app_shows_the_result(): void
    {
        $this->seedContent();
        User::query()->forceCreate(['name' => 'Hana', 'email' => 'hana@example.com', 'email_verified_at' => now(), 'password' => Hash::make('secret123'), 'audience' => 'medical']);
        Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn');
        $q = app(\App\Services\ContentAccess::class)->freeSet('medical')->first();
        $res = \App\Web\ApiBridge::call(\App\Http\Controllers\Api\V1\QuizController::class, 'start', ['source' => 'questions', 'question_ids' => [$q]], verb: 'POST');
        \App\Web\ApiBridge::call(\App\Http\Controllers\Api\V1\QuizController::class, 'finish', args: ['session' => $res['session']['id']], verb: 'POST');

        $this->get(route('webapp.quiz', $res['session']['id']))->assertOk()->assertSee('Result')->assertSee('pass mark');
    }
}
