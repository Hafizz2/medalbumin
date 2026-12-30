<?php

namespace Tests\Feature;

use App\Listeners\SendOrderNotifications;
use App\Mail\OrderApprovedMail;
use App\Mail\OrderRejectedMail;
use App\Mail\OrderSubmittedAdminMail;
use App\Mail\PaymentLinkMail;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\Channels\ExpoPushChannel;
use App\Services\ContentAccess;
use App\Services\Payments\OrderService;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Emails and pushes around a website payment. All of them go through the queue. */
class OrderNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    private PaymentMethod $cbe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
        $this->plan = Plan::query()->where('slug', 'semester')->first();
        $this->plan->update(['price' => 899, 'is_active' => true]);
        $this->cbe = PaymentMethod::query()->create(['name' => 'CBE', 'account_name' => 'MedAlbumin PLC', 'account_number' => '1000123456789', 'is_active' => true]);
    }

    private function payer(): User
    {
        return User::query()->forceCreate(['name' => 'Hana Tesfaye', 'email' => 'hana'.random_int(1, 99999).'@example.com', 'email_verified_at' => now()]);
    }

    private function orders(): OrderService
    {
        return app(OrderService::class);
    }

    public function test_listeners_run_on_the_queue(): void
    {
        Queue::fake();
        $order = $this->orders()->submit($this->orders()->openFor($this->payer(), $this->plan), $this->cbe, 'FT1', null);
        $this->orders()->approve($order, $this->superAdmin());

        Queue::assertPushed(CallQueuedListener::class, fn ($job) => $job->class === SendOrderNotifications::class && $job->method === 'submitted');
        Queue::assertPushed(CallQueuedListener::class, fn ($job) => $job->class === SendOrderNotifications::class && $job->method === 'approved');
    }

    public function test_payment_team_is_told_about_each_new_submission(): void
    {
        Mail::fake();
        $finance = User::query()->forceCreate(['name' => 'Finance', 'email' => 'finance@test.local', 'password' => 'secret-password', 'is_staff' => true]);
        $finance->assignRole('Finance');
        $editor = User::query()->forceCreate(['name' => 'Editor', 'email' => 'editor@test.local', 'password' => 'secret-password', 'is_staff' => true]);
        $editor->assignRole('Content editor');

        $order = $this->orders()->submit($this->orders()->openFor($this->payer(), $this->plan), $this->cbe, 'FT1', null);

        Mail::assertQueued(OrderSubmittedAdminMail::class, fn ($m) => $m->hasTo('finance@test.local') && $m->order->is($order));
        Mail::assertNotQueued(OrderSubmittedAdminMail::class, fn ($m) => $m->hasTo('editor@test.local'));
        $html = (new OrderSubmittedAdminMail($order->fresh()))->render();
        $this->assertStringContainsString($order->code, $html);
        $this->assertStringContainsString('Confirm the money is in the account before you approve.', $html);
    }

    public function test_approval_sends_email_and_push_with_no_payment_wording(): void
    {
        Mail::fake();
        Notification::fake();
        $user = $this->payer();
        $order = $this->orders()->submit($this->orders()->openFor($user, $this->plan), $this->cbe, 'FT1', null);
        $this->orders()->approve($order, $this->superAdmin());

        Mail::assertQueued(OrderApprovedMail::class, fn ($m) => $m->hasTo($user->email));
        Notification::assertSentTo($user, AppNotification::class, function (AppNotification $n, array $channels) {
            $this->assertSame('access_active', $n->type);
            $this->assertSame('Your full access is active', $n->title);
            $this->assertDoesNotMatchRegularExpression('/pay|price|birr|etb|website|upgrade|buy/i', $n->title.' '.$n->body);

            return in_array(ExpoPushChannel::class, $channels, true) && in_array('database', $channels, true);
        });

        // Approving again sends nothing more.
        $this->orders()->approve($order->fresh(), $this->superAdmin());
        Notification::assertSentToTimes($user, AppNotification::class, 1);
        Mail::assertQueued(OrderApprovedMail::class, 1);
    }

    public function test_rejection_is_emailed_and_never_shown_in_the_app(): void
    {
        Mail::fake();
        Notification::fake();
        $user = $this->payer();
        $order = $this->orders()->submit($this->orders()->openFor($user, $this->plan), $this->cbe, 'FT1', null);
        $this->orders()->reject($order, $this->superAdmin(), 'We received ETB 500, not ETB 899.');

        Mail::assertQueued(OrderRejectedMail::class, fn ($m) => $m->hasTo($user->email));
        Notification::assertNothingSentTo($user);
        $html = (new OrderRejectedMail($order->fresh()))->render();
        $this->assertStringContainsString('We received ETB 500, not ETB 899.', $html);
        $this->assertStringContainsString('/pay/u/'.$user->id, $html);   // a fresh signed link to resend
    }

    public function test_one_reminder_after_the_free_questions_unless_already_paid(): void
    {
        Mail::fake();
        Setting::put('guest_question_count', 2);
        Setting::put('free_question_count', 3);
        $this->student(['email' => 'free@example.com', 'phone' => null]);
        $user = User::query()->where('email', 'free@example.com')->first();

        $id = $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 10])->assertCreated()->json('session.id');
        $ids = app(ContentAccess::class)->freeSet('medical')->all();
        foreach (array_slice($ids, 0, 2) as $qid) {
            $this->postJson("/api/v1/quiz-sessions/{$id}/answers", ['question_id' => $qid, 'option' => 'A'])->assertOk();
        }
        Mail::assertNotQueued(PaymentLinkMail::class);

        $this->postJson("/api/v1/quiz-sessions/{$id}/answers", ['question_id' => $ids[2], 'option' => 'B'])->assertOk();
        Mail::assertQueued(PaymentLinkMail::class, fn ($m) => $m->purpose === 'reminder' && $m->hasTo('free@example.com'));
        $this->assertNotNull($user->fresh()->free_done_reminded_at);

        // Only once.
        $id2 = $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 10])->json('session.id');
        $this->postJson("/api/v1/quiz-sessions/{$id2}/answers", ['question_id' => $ids[0], 'option' => 'A']);
        Mail::assertQueued(PaymentLinkMail::class, 1);
    }

    public function test_no_reminder_after_a_payment_was_sent_or_for_guests(): void
    {
        Mail::fake();
        Setting::put('guest_question_count', 1);
        Setting::put('free_question_count', 1);
        $user = $this->student(['email' => 'paid@example.com', 'phone' => null]);
        $this->orders()->submit($this->orders()->openFor($user, $this->plan), $this->cbe, 'FT5', null);

        $only = app(ContentAccess::class)->freeSet('medical')->first();
        $id = $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 10])->json('session.id');
        $this->postJson("/api/v1/quiz-sessions/{$id}/answers", ['question_id' => $only, 'option' => 'A'])->assertOk();

        $guest = $this->student(['is_guest' => true, 'phone' => null, 'email' => null]);
        $gid = $this->postJson('/api/v1/quiz-sessions', ['source' => 'builder', 'size' => 10])->json('session.id');
        $this->postJson("/api/v1/quiz-sessions/{$gid}/answers", ['question_id' => $only, 'option' => 'A'])->assertOk();

        Mail::assertNotQueued(PaymentLinkMail::class, fn ($m) => $m->purpose === 'reminder');
        $this->assertNull($guest->fresh()->free_done_reminded_at);
    }

    public function test_payment_link_email_has_a_working_signed_link(): void
    {
        $user = $this->payer();
        $mail = new PaymentLinkMail($user, 'welcome');
        $html = $mail->render();
        $this->assertStringContainsString('Get full access', $html);
        $this->assertStringContainsString(config('services.support.email'), $html);   // branded footer
        $this->assertNotSame('', $mail->url);
        $this->get($mail->url)->assertRedirect(route('pay.show'));
    }
}
