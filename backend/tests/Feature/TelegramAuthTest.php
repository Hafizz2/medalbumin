<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Otp\TelegramGatewayChannel;
use App\Services\OtpService;
use App\Services\Telegram\TelegramLogin;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent(false);
        config(['services.telegram.client_id' => '7123456789', 'services.telegram.client_secret' => 'secret']);
    }

    private function identity(array $over = []): array
    {
        return $over + ['sub' => 'tg-sub-1', 'telegram_id' => '555000111', 'name' => 'Hana Tesfaye', 'username' => 'hana_t', 'photo' => null, 'phone' => '251912345678'];
    }

    public function test_app_redeems_ticket_for_token_and_links_existing_phone_account(): void
    {
        $existing = User::query()->forceCreate(['phone' => '+251912345678', 'name' => null]);
        $ticket = app(TelegramLogin::class)->issueTicket($this->identity(), ['intent' => 'app']);

        $res = $this->postJson('/api/v1/auth/telegram', ['ticket' => $ticket, 'device_id' => 'phone-1', 'platform' => 'ios'])->assertOk();
        $this->assertSame($existing->id, $res->json('user.id'));
        $this->assertSame('Hana Tesfaye', $existing->fresh()->name);
        $this->assertSame('555000111', $existing->fresh()->telegram_id);

        // Tickets are single-use.
        $this->postJson('/api/v1/auth/telegram', ['ticket' => $ticket, 'device_id' => 'phone-1'])->assertUnprocessable();
    }

    public function test_id_token_is_verified_against_telegram_keys(): void
    {
        $pem = file_get_contents(base_path('tests/fixtures/test-rsa-key.pem'));
        $details = openssl_pkey_get_details(openssl_pkey_get_private($pem));
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        Http::fake(['oauth.telegram.org/.well-known/jwks.json' => Http::response(['keys' => [[
            'kty' => 'RSA', 'kid' => 'k1', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e']),
        ]]])]);

        $claims = ['iss' => 'https://oauth.telegram.org', 'aud' => '7123456789', 'sub' => 'abc', 'id' => 777, 'name' => 'Abel M', 'phone_number' => '251911111111', 'iat' => time(), 'exp' => time() + 600];
        $token = JWT::encode($claims, $pem, 'RS256', 'k1');
        $this->postJson('/api/v1/auth/telegram', ['id_token' => $token, 'device_id' => 'd1'])->assertOk()->assertJsonPath('user.phone', '+251911111111');

        // Wrong audience is rejected.
        Cache::forget('jwks.telegram');
        $bad = JWT::encode(['aud' => 'someone-else'] + $claims, $pem, 'RS256', 'k1');
        $this->postJson('/api/v1/auth/telegram', ['id_token' => $bad, 'device_id' => 'd2'])->assertUnprocessable();
    }

    public function test_redirect_only_returns_tickets_to_the_app(): void
    {
        $res = $this->get('/auth/telegram/redirect?intent=app&return_to='.urlencode('https://evil.example/steal'));
        $res->assertRedirect();
        $this->assertStringStartsWith('https://oauth.telegram.org/auth?', $res->headers->get('Location'));
        parse_str(parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $state = Cache::get('tg-login:'.$q['state']);
        $this->assertSame('medalbumin://auth/telegram', $state['context']['return_to']); // evil URL replaced
    }

    /** Fakes Telegram's token + key endpoints and returns the login `state` for a callback. */
    private function fakeTelegramLogin(string $intent, array $claims = []): string
    {
        $pem = file_get_contents(base_path('tests/fixtures/test-rsa-key.pem'));
        $details = openssl_pkey_get_details(openssl_pkey_get_private($pem));
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $token = JWT::encode($claims + ['iss' => 'https://oauth.telegram.org', 'aud' => '7123456789', 'sub' => 'tg-9', 'id' => 900900, 'name' => 'Sara Bekele', 'preferred_username' => 'sara_b', 'iat' => time(), 'exp' => time() + 600], $pem, 'RS256', 'k1');
        Http::fake([
            'oauth.telegram.org/token' => Http::response(['id_token' => $token]),
            'oauth.telegram.org/.well-known/jwks.json' => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e'])]]]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
        ]);
        $res = $this->get('/auth/telegram/redirect?intent='.$intent);
        parse_str(parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);

        return $q['state'];
    }

    public function test_bot_access_is_requested_once_the_bot_token_is_set(): void
    {
        $scope = fn () => (parse_str(parse_url($this->get('/auth/telegram/redirect?intent=web')->headers->get('Location'), PHP_URL_QUERY), $q) ?: $q['scope']);
        $this->assertSame('openid profile phone', $scope());
        config(['services.telegram.bot_token' => '123:abc']);
        $this->assertSame('openid profile phone telegram:bot_access', $scope());
    }

    public function test_telegram_on_the_payment_page_opens_only_that_page_and_sends_the_link_by_bot(): void
    {
        config(['services.telegram.bot_token' => '123:abc']);
        \App\Models\Plan::query()->firstOrFail()->update(['price' => 899, 'is_active' => true]);
        $state = $this->fakeTelegramLogin('pay');

        $this->get('/auth/telegram/callback?code=c1&state='.$state)->assertRedirect(route('pay.show'));
        $user = User::query()->where('telegram_id', '900900')->firstOrFail();
        $this->assertSame($user->id, session(\App\Services\Payments\PayLink::SESSION_KEY));
        $this->assertGuest();                       // not a full sign-in
        $this->assertNotNull($user->pay_link_sent_at);

        // The welcome message went out through the bot (queue is sync in tests), with a signed link.
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.telegram.org/bot123:abc/sendMessage')
            && (string) $r['chat_id'] === '900900'
            && str_contains($r['reply_markup']['inline_keyboard'][0][0]['url'], '/pay/u/'.$user->id)
            && ! str_contains($r['text'], '<script'));
        $page = $this->get(route('pay.show'))->assertOk();
        $page->assertSee($user->orders()->firstOrFail()->code);
    }

    public function test_web_app_guest_keeps_answers_when_signing_in_with_telegram(): void
    {
        $guest = User::query()->forceCreate(['is_guest' => true]);
        $device = \App\Models\Device::query()->create(['user_id' => $guest->id, 'device_id' => 'web-'.str_repeat('a', 24), 'platform' => 'web']);
        $this->actingAs($guest)->withSession(['web_device_id' => $device->id]);
        $state = $this->fakeTelegramLogin('webapp');

        $this->get('/auth/telegram/callback?code=c1&state='.$state)->assertRedirect();
        $this->assertSame($guest->id, auth()->id());
        $this->assertFalse($guest->fresh()->is_guest);
        $this->assertSame('900900', $guest->fresh()->telegram_id);
    }

    public function test_telegram_only_student_gets_order_updates_from_the_bot_and_admins_get_the_group_alert(): void
    {
        config(['services.telegram.bot_token' => '123:abc', 'services.telegram.admin_chat_id' => '-100777']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::query()->forceCreate(['name' => 'Sara Bekele', 'telegram_id' => '900900', 'telegram_username' => 'sara_b']);
        $plan = \App\Models\Plan::query()->where('slug', 'semester')->first() ?? \App\Models\Plan::query()->firstOrFail();
        $plan->update(['price' => 899, 'is_active' => true]);
        $method = \App\Models\PaymentMethod::query()->create(['name' => 'Telebirr', 'account_name' => 'MedAlbumin', 'account_number' => '0911000000', 'is_active' => true]);
        $orders = app(\App\Services\Payments\OrderService::class);

        $order = $orders->submit($orders->openFor($user, $plan), $method, 'tx 55', null);
        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '-100777' && str_contains($r['text'], $order->code) && str_contains($r['text'], 'TX55')
            && str_contains($r['text'], 'Confirm the money is in the account first.'));

        $orders->reject($order, $this->superAdmin(), 'Amount did not match <b>');
        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '900900' && str_contains($r['text'], 'Amount did not match &lt;b&gt;'));

        $order = $orders->submit($order->fresh(), $method, 'TX56', null);
        $orders->approve($order, $this->superAdmin());
        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '900900' && str_contains($r['text'], 'Your full access is active'));
        \Illuminate\Support\Facades\Mail::assertNothingQueued();
    }

    /** Signs Login Widget fields the way Telegram does. */
    private function widgetFields(array $fields, string $botToken = '777:widget-token'): array
    {
        ksort($fields);
        $check = implode("\n", array_map(fn ($k, $v) => "$k=$v", array_keys($fields), $fields));

        return $fields + ['hash' => hash_hmac('sha256', $check, hash('sha256', $botToken, true))];
    }

    public function test_login_widget_works_with_only_the_bot_token(): void
    {
        config(['services.telegram.client_id' => null, 'services.telegram.client_secret' => null,
            'services.telegram.bot_token' => '777:widget-token', 'services.telegram.bot_username' => '@MedAlbuminBot']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $this->assertSame('widget', app(TelegramLogin::class)->mode());
        $this->getJson('/api/v1/config')->assertJsonPath('auth.telegram_login', true);

        // The redirect shows our Telegram button (Telegram.Login.auth for bot 777, asking to message
        // the student), returning to the callback with a state.
        $page = $this->get('/auth/telegram/redirect?intent=webapp')->assertOk()
            ->assertSee('telegram-widget.js', false)->assertSee('var botId = "777"', false)->assertSee("request_access: 'write'", false)
            ->assertDontSee('777:widget-token', false);
        preg_match('/var authUrl = ("[^"]+");/', $page->getContent(), $m);
        parse_str(parse_url(json_decode($m[1]), PHP_URL_QUERY), $q);

        $fields = $this->widgetFields(['id' => '424242', 'first_name' => 'Liya', 'last_name' => 'Kebede', 'username' => 'liya_k', 'auth_date' => (string) time()]);
        $this->get('/auth/telegram/callback?'.http_build_query($fields + ['state' => $q['state']]))->assertRedirect(route('webapp.hub'));
        $user = User::query()->where('telegram_id', '424242')->firstOrFail();
        $this->assertSame('Liya Kebede', $user->name);
        $this->assertSame($user->id, auth()->id());

        // A changed field, a wrong token or old data is refused.
        $state = app(TelegramLogin::class)->startWidget(['intent' => 'web']);
        $bad = $this->widgetFields(['id' => '424242', 'first_name' => 'Liya', 'auth_date' => (string) time()]);
        $bad['first_name'] = 'Eve';
        $this->get('/auth/telegram/callback?'.http_build_query($bad + ['state' => $state]))->assertRedirect(route('account.login'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(TelegramLogin::class)->verifyWidget($this->widgetFields(['id' => '1', 'auth_date' => (string) (time() - 3 * 86400)]));
    }

    public function test_email_account_connects_telegram_through_the_bot_and_gets_updates_there_too(): void
    {
        config(['services.telegram.bot_token' => '777:widget-token', 'services.telegram.bot_username' => 'MedAlbuminBot']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $user = $this->student(['email' => 'abel@example.com', 'phone' => null]);

        $link = $this->getJson('/api/v1/me/telegram-link')->assertOk()->assertJsonPath('connected', false)->json('url');
        $this->assertStringStartsWith('https://t.me/MedAlbuminBot?start=', $link);
        $token = substr($link, strpos($link, '=') + 1);

        $update = ['message' => ['text' => '/start '.$token, 'chat' => ['id' => 5151, 'type' => 'private'], 'from' => ['id' => 5151, 'username' => 'abel_m']]];
        $this->postJson('/webhooks/telegram-bot', $update)->assertStatus(401);  // no secret
        $this->postJson('/webhooks/telegram-bot', $update, ['X-Telegram-Bot-Api-Secret-Token' => \App\Services\Telegram\TelegramConnect::webhookSecret()])->assertOk();
        $this->assertSame('5151', $user->fresh()->telegram_id);
        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '5151' && str_contains($r['text'], 'Telegram connected'));

        // Tokens are single-use.
        $this->postJson('/webhooks/telegram-bot', $update, ['X-Telegram-Bot-Api-Secret-Token' => \App\Services\Telegram\TelegramConnect::webhookSecret()])->assertOk();
        Http::assertSent(fn ($r) => str_contains($r['text'] ?? '', 'expired'));

        // The payment link now goes by email and by Telegram.
        \Illuminate\Support\Facades\Mail::fake();
        app(\App\Services\Payments\PaymentEmails::class)->sendLink($user->fresh(), 'new_link');
        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\PaymentLinkMail::class);
        Http::assertSent(fn ($r) => (string) ($r['chat_id'] ?? '') === '5151' && str_contains($r['reply_markup']['inline_keyboard'][0][0]['url'] ?? '', '/pay/u/'.$user->id));
    }

    public function test_gateway_channel_sends_code_and_maps_errors(): void
    {
        Http::fake([
            'gatewayapi.telegram.org/sendVerificationMessage' => Http::sequence()
                ->push(['ok' => true, 'result' => ['request_id' => 'req-1', 'phone_number' => '+251912345678', 'request_cost' => 0.01]])
                ->push(['ok' => false, 'error' => 'PHONE_NUMBER_INVALID']),
            'gatewayapi.telegram.org/checkVerificationStatus' => Http::response(['ok' => true, 'result' => []]),
        ]);
        $this->app->bind(\App\Services\Otp\OtpChannel::class, fn () => new TelegramGatewayChannel('token-123'));

        $this->postJson('/api/v1/auth/otp/send', ['phone' => '0912345678'])->assertOk()->assertJsonPath('channel', 'telegram')->assertJsonMissing(['debug_code']);
        $this->assertDatabaseHas('otp_codes', ['phone' => '+251912345678', 'provider_request_id' => 'req-1', 'channel' => 'telegram']);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer token-123') && $r['phone_number'] === '+251912345678' && strlen($r['code']) === 6);

        $this->postJson('/api/v1/auth/otp/send', ['phone' => '0922222222'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_gateway_delivery_report_signature(): void
    {
        config(['services.telegram_gateway.token' => 'tok']);
        \App\Models\OtpCode::query()->create(['phone' => '+251912345678', 'provider_request_id' => 'req-9', 'code_hash' => 'x', 'expires_at' => now()->addMinutes(5)]);
        $body = json_encode(['request_id' => 'req-9', 'delivery_status' => ['status' => 'delivered', 'updated_at' => time()]]);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts."\n".$body, hash('sha256', 'tok', true));

        $this->call('POST', '/webhooks/telegram-gateway', [], [], [], ['HTTP_X_REQUEST_TIMESTAMP' => $ts, 'HTTP_X_REQUEST_SIGNATURE' => 'bad', 'CONTENT_TYPE' => 'application/json'], $body)->assertStatus(401);
        $this->call('POST', '/webhooks/telegram-gateway', [], [], [], ['HTTP_X_REQUEST_TIMESTAMP' => $ts, 'HTTP_X_REQUEST_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->assertDatabaseHas('otp_codes', ['provider_request_id' => 'req-9', 'delivery_status' => 'delivered']);
    }

    public function test_website_phone_code_login(): void
    {
        $this->post(route('account.login.code'), ['phone' => '0912345678'])->assertSessionHas('status');
        $code = \App\Models\OtpCode::query()->latest('id')->first();
        // Read the code back from the log channel output (debug mode) via a fresh send is not needed: replace the hash.
        $code->update(['code_hash' => \Illuminate\Support\Facades\Hash::make('123456')]);
        $this->post(route('account.login.verify'), ['code' => '123456'])->assertRedirect(route('account'));
        $this->assertAuthenticated();
        $this->assertSame('+251912345678', auth()->user()->phone);
        $this->assertSame('+251912345678', OtpService::normalizePhone('0912345678'));
    }
}
