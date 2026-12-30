<?php

namespace Tests\Feature;

use App\Mail\PaymentLinkMail;
use App\Mail\VerificationCodeMail;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\OrderService;
use App\Services\Payments\PayLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The website payment page reached from the emailed link. */
class PayPageTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    private PaymentMethod $cbe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
        Storage::fake('local');
        Storage::fake('public');
        Plan::query()->update(['is_active' => false]);
        $this->plan = Plan::query()->where('slug', 'semester')->first();
        $this->plan->update(['price' => 899, 'is_active' => true]);
        $this->cbe = PaymentMethod::query()->create(['name' => 'CBE', 'account_name' => 'MedAlbumin PLC', 'account_number' => '1000123456789', 'is_active' => true]);
    }

    private function payer(array $attrs = []): User
    {
        return User::query()->forceCreate($attrs + ['name' => 'Hana Tesfaye', 'email' => 'hana'.random_int(1, 99999).'@example.com', 'email_verified_at' => now()]);
    }

    private function openLink(User $user)
    {
        return $this->get(PayLink::for($user));
    }

    public function test_signup_emails_the_payment_link_once(): void
    {
        Mail::fake();
        $this->postJson('/api/v1/auth/email/register', ['name' => 'Abebe Kebede', 'email' => 'abebe@example.com', 'password' => 'secret123'])->assertOk();
        $code = null;
        Mail::assertSent(VerificationCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $this->postJson('/api/v1/auth/email/verify', ['email' => 'abebe@example.com', 'code' => $code, 'device_id' => 'p1'])->assertOk();

        Mail::assertQueued(PaymentLinkMail::class, fn ($m) => $m->purpose === 'welcome' && $m->hasTo('abebe@example.com'));
        $user = User::query()->where('email', 'abebe@example.com')->first();
        $this->assertNotNull($user->pay_link_sent_at);

        // Never twice.
        app(\App\Services\Payments\PaymentEmails::class)->afterSignup($user->fresh());
        Mail::assertQueued(PaymentLinkMail::class, 1);
    }

    public function test_the_link_opens_only_the_payment_page(): void
    {
        $user = $this->payer();
        $this->openLink($user)->assertRedirect(route('pay.show'));

        $page = $this->get(route('pay.show'))->assertOk()
            ->assertSee('Hi Hana')->assertSee('ETB 899.00')->assertSee('1000123456789')->assertSee('Copy');
        $order = $user->orders()->first();
        $this->assertSame(Order::AWAITING, $order->status);
        $page->assertSee($order->code);

        // It does not sign the student in to the account or the web app.
        $this->assertGuest();
        $this->get('/app')->assertRedirect(route('webapp.welcome'));
        $this->get('/account')->assertRedirect();
        $this->assertGuest();
    }

    public function test_expired_or_altered_links_are_refused(): void
    {
        $user = $this->payer();
        $other = $this->payer();
        $url = PayLink::for($user);

        // Altered: another student id with the same signature, or a changed signature.
        $this->get(str_replace('/u/'.$user->id.'?', '/u/'.$other->id.'?', $url))->assertForbidden()->assertSee('not valid');
        // Always change the first character (a fixed "0" left the link valid 1 time in 16).
        $altered = preg_replace_callback('/signature=([a-f0-9])/', fn ($m) => 'signature='.($m[1] === '0' ? '1' : '0'), $url);
        $this->assertNotSame($url, $altered);
        $this->get($altered)->assertForbidden();
        $this->get(route('pay.show'))->assertRedirect(route('pay.new-link'));

        // Expired after 7 days.
        $this->travel(PayLink::DAYS)->days();
        $this->travel(1)->minutes();
        $this->get($url)->assertForbidden()->assertSee('expired')->assertSee(route('pay.new-link'), false);
        $this->get(route('pay.show'))->assertRedirect(route('pay.new-link'));
    }

    public function test_new_link_request_never_reveals_accounts(): void
    {
        Mail::fake();
        $user = $this->payer(['email' => 'sara@example.com']);

        $this->post(route('pay.new-link.send'), ['email' => 'nobody@example.com'])->assertRedirect(route('pay.new-link'))->assertSessionHas('status');
        Mail::assertNothingQueued();
        $this->post(route('pay.new-link.send'), ['email' => 'SARA@example.com'])->assertRedirect(route('pay.new-link'))->assertSessionHas('status');
        Mail::assertQueued(PaymentLinkMail::class, fn ($m) => $m->purpose === 'new_link' && $m->user->is($user));
    }

    public function test_submitting_a_payment_puts_it_in_review(): void
    {
        $user = $this->payer();
        $this->openLink($user);
        $this->get(route('pay.show'));
        $order = $user->orders()->first();

        // Nothing sent: refused.
        $this->post(route('pay.submit'), ['order' => $order->code, 'payment_method_id' => $this->cbe->id])->assertSessionHasErrors('transaction_number');
        // Wrong file types and big files: refused.
        $this->post(route('pay.submit'), ['order' => $order->code, 'payment_method_id' => $this->cbe->id, 'screenshot' => UploadedFile::fake()->create('r.pdf', 100, 'application/pdf')])->assertSessionHasErrors('screenshot');
        $this->post(route('pay.submit'), ['order' => $order->code, 'payment_method_id' => $this->cbe->id, 'screenshot' => UploadedFile::fake()->image('big.jpg')->size(5200)])->assertSessionHasErrors('screenshot');
        // The amount can't be sent from the browser: it is ignored.
        $this->post(route('pay.submit'), [
            'order' => $order->code, 'payment_method_id' => $this->cbe->id, 'amount' => 1,
            'transaction_number' => ' ft26 286xk31 ', 'screenshot' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertRedirect(route('pay.show'))->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(Order::PENDING, $order->status);
        $this->assertSame('899.00', $order->amount);
        $this->assertSame('FT26286XK31', $order->transaction_number);
        Storage::disk('local')->assertExists($order->screenshot_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->get(route('pay.show'))->assertOk()->assertSee('Pending review')->assertSee('1–3 hours')->assertDontSee('Send for review');
    }

    public function test_duplicate_transaction_number_on_the_page(): void
    {
        $a = $this->payer();
        app(OrderService::class)->submit(app(OrderService::class)->openFor($a, $this->plan), $this->cbe, 'FT999', null);

        $b = $this->payer();
        $this->openLink($b);
        $this->get(route('pay.show'));
        $this->post(route('pay.submit'), ['order' => $b->orders()->first()->code, 'payment_method_id' => $this->cbe->id, 'transaction_number' => 'ft999'])
            ->assertSessionHasErrors(['transaction_number' => 'This transaction number was already used for another payment. Check the number, or contact support if you think this is a mistake.']);
        $this->assertSame(Order::AWAITING, $b->orders()->first()->status);
    }

    public function test_rejected_payment_shows_the_reason_and_can_be_resent(): void
    {
        $user = $this->payer();
        $orders = app(OrderService::class);
        $order = $orders->submit($orders->openFor($user, $this->plan), $this->cbe, 'FT1', null);
        $orders->reject($order, $this->superAdmin(), 'The amount was ETB 500, not ETB 899.');

        $this->openLink($user);
        $this->get(route('pay.show'))->assertOk()->assertSee('could not confirm')->assertSee('The amount was ETB 500, not ETB 899.')->assertSee('Send for review');
        $this->post(route('pay.submit'), ['order' => $order->code, 'payment_method_id' => $this->cbe->id, 'transaction_number' => 'FT2'])->assertSessionHasNoErrors();
        $this->assertSame(Order::PENDING, $order->fresh()->status);
    }

    public function test_screenshots_are_private(): void
    {
        $owner = $this->payer();
        $orders = app(OrderService::class);
        $order = $orders->submit($orders->openFor($owner, $this->plan), $this->cbe, null, UploadedFile::fake()->image('pay.png'));

        // Nobody signed in, another student, a student via the app token: no.
        $this->get(route('pay.screenshot', $order))->assertNotFound();
        $this->openLink($this->payer());
        $this->get(route('pay.screenshot', $order))->assertNotFound();
        $this->assertContains($this->get('/storage/'.$order->screenshot_path)->status(), [403, 404]);

        // The owner: yes.
        $this->openLink($owner);
        $this->get(route('pay.screenshot', $order))->assertOk();
    }

    public function test_payment_submission_is_rate_limited(): void
    {
        $user = $this->payer();
        $this->openLink($user);
        $this->get(route('pay.show'));
        $code = $user->orders()->first()->code;
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('pay.submit'), ['order' => $code, 'payment_method_id' => $this->cbe->id]);
        }
        $this->post(route('pay.submit'), ['order' => $code, 'payment_method_id' => $this->cbe->id])->assertStatus(429);
    }

    public function test_try_free_questions_on_the_website_then_sign_up_keeps_progress(): void
    {
        Mail::fake();
        \Livewire\Livewire::test(\App\Livewire\Web\Login::class)->call('tryFree')->assertRedirect(route('webapp.hub'));
        $guest = auth()->user();
        $this->assertTrue($guest->is_guest);
        $guest->forceFill(['audience' => 'medical'])->save();
        $this->get('/app')->assertOk()->assertSee('free questions left')->assertSee('Create a free account');

        \Livewire\Livewire::test(\App\Livewire\Web\Login::class)
            ->set('mode', 'signup')->set('name', 'Meron A')->set('email', 'meron@example.com')->set('password', 'secret123')
            ->call('signUp')->assertSet('step', 'verify');
        $code = null;
        Mail::assertSent(VerificationCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        \Livewire\Livewire::test(\App\Livewire\Web\Login::class)->set('email', 'meron@example.com')->set('code', $code)->call('verify');

        $guest->refresh();
        $this->assertFalse($guest->is_guest);
        $this->assertSame('meron@example.com', $guest->email);
        Mail::assertQueued(PaymentLinkMail::class, fn ($m) => $m->purpose === 'welcome');
    }
}
