<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use App\Models\WebPushSubscription;
use App\Notifications\AppNotification;
use App\Notifications\Channels\ExpoPushChannel;
use App\Notifications\Channels\WebPushChannel;
use App\Services\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Browser push for the web app (medalbumin.com/app). */
class WebPushTest extends TestCase
{
    use RefreshDatabase;

    private array $sub = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123', 'keys' => ['p256dh' => 'BPublicKeyFromTheBrowser', 'auth' => 'authsecret']];

    protected function setUp(): void
    {
        parent::setUp();
        // A fixed test-only key pair (made with Node's crypto; Windows PHP can't make EC keys without openssl.cnf).
        config(['services.webpush.public_key' => 'BPqmbDl3A-z7DN-x0PAIynzBysS4Q2hCXfhQOPE2706oGiDOCx70P78ZOvMqxHhDnSlmbONi6qmNF3jpesN0FlM', 'services.webpush.private_key' => 'GhYt_W4NCvaNPUedKVsNkXoLwCI_dzldCWANunBJdP8']);
    }

    private function webUser(array $attrs = []): User
    {
        $user = User::query()->forceCreate($attrs + ['name' => 'Hana', 'email' => 'hana'.random_int(1, 99999).'@example.com', 'email_verified_at' => now()]);
        $device = Device::query()->create(['user_id' => $user->id, 'device_id' => 'web-'.str_repeat('a', 24), 'platform' => 'web']);
        $this->actingAs($user)->withSession(['web_device_id' => $device->id]);

        return $user;
    }

    public function test_a_browser_subscribes_once_and_can_unsubscribe(): void
    {
        $user = $this->webUser();
        $this->postJson(route('webapp.push.store'), $this->sub)->assertOk();
        $this->postJson(route('webapp.push.store'), $this->sub)->assertOk();
        $this->assertSame(1, WebPushSubscription::query()->where('user_id', $user->id)->count());

        $this->postJson(route('webapp.push.store'), ['endpoint' => 'http://insecure.example/x'] + $this->sub)->assertUnprocessable();

        $this->postJson(route('webapp.push.destroy'), ['endpoint' => $this->sub['endpoint']])->assertOk();
        $this->assertSame(0, WebPushSubscription::query()->count());
    }

    public function test_guests_and_signed_out_browsers_cannot_subscribe(): void
    {
        $this->postJson(route('webapp.push.store'), $this->sub)->assertStatus(302); // to the welcome screen
        $this->webUser(['is_guest' => true, 'email' => null]);
        $this->postJson(route('webapp.push.store'), $this->sub)->assertForbidden();
    }

    public function test_profile_shows_the_switch_only_to_accounts(): void
    {
        $this->seedContent(false);
        $this->webUser();
        $this->get('/app/profile')->assertOk()->assertSee('Notifications on this computer')->assertSee('name="vapid-key"', false);
    }

    public function test_access_notice_goes_to_phones_and_browsers(): void
    {
        $user = $this->webUser();
        $this->postJson(route('webapp.push.store'), $this->sub)->assertOk();

        $sent = [];
        $this->mock(WebPushService::class, function ($m) use (&$sent) {
            $m->shouldReceive('isConfigured')->andReturn(true);
            $m->shouldReceive('send')->andReturnUsing(function (Collection $subs, array $payload) use (&$sent) {
                $sent[] = [$subs->count(), $payload];

                return 1;
            });
        });

        $note = AppNotification::accessActive('1 Feb 2027');
        $this->assertSame(['database', ExpoPushChannel::class, WebPushChannel::class], $note->via($user));
        app(WebPushChannel::class)->send($user, $note);

        $this->assertSame(1, $sent[0][0]);
        $this->assertSame('Your full access is active', $sent[0][1]['title']);
        $this->assertSame('/app', $sent[0][1]['url']);
    }

    public function test_without_keys_only_the_phone_push_is_used(): void
    {
        config(['services.webpush.public_key' => null]);
        $user = User::query()->forceCreate(['name' => 'A']);
        $this->assertSame(['database', ExpoPushChannel::class], AppNotification::accessActive('x')->via($user));
    }

    public function test_deleting_the_account_removes_its_browsers(): void
    {
        $this->seedContent(false);
        $user = $this->webUser(['password' => 'secret-pass-1']);
        $this->postJson(route('webapp.push.store'), $this->sub)->assertOk();
        app(\App\Services\AccountDeletion::class)->delete($user);
        $this->assertSame(0, WebPushSubscription::query()->count());
    }
}
