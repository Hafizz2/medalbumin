<?php

namespace Tests\Feature;

use App\Livewire\Admin\Orders;
use App\Logging\TelegramErrorHandler;
use App\Services\Telegram\PaymentAlerts;
use App\Services\Telegram\TelegramConnect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Monolog\Logger;
use Tests\TestCase;

class TelegramAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_manage_who_gets_payment_alerts_and_every_chat_is_alerted(): void
    {
        config(['services.telegram.bot_token' => '123:abc', 'services.telegram.admin_chat_id' => '555']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $this->seedContent(false);
        $admin = $this->superAdmin();

        Livewire::actingAs($admin)->test(Orders::class)
            ->set('alertLabel', 'Abebe')->set('alertChat', 'not-a-chat')->call('addAlertChat')->assertHasErrors('alertChat')
            ->set('alertChat', ' 1698935775 ')->call('addAlertChat')->assertHasNoErrors()
            ->set('alertLabel', 'Payments group')->set('alertChat', '-1001234567890')->call('addAlertChat')->assertHasNoErrors()
            ->set('alertLabel', 'Again')->set('alertChat', '1698935775')->call('addAlertChat')->assertHasErrors('alertChat')
            ->assertSee('Payments group')->assertSee('TELEGRAM_ADMIN_CHAT_ID')
            ->call('testAlertChat', '-1001234567890');

        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '-1001234567890' && str_contains($r['text'], 'MedAlbumin test'));
        $this->assertSame(['1698935775', '-1001234567890', '555'], PaymentAlerts::chatIds());

        Livewire::actingAs($admin)->test(Orders::class)->call('removeAlertChat', '1698935775');
        $this->assertSame(['-1001234567890', '555'], PaymentAlerts::chatIds());
    }

    public function test_bot_tells_people_and_groups_their_chat_id(): void
    {
        config(['services.telegram.bot_token' => '123:abc']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $connect = app(TelegramConnect::class);

        $connect->handle(['message' => ['text' => '/id', 'from' => ['id' => 42], 'chat' => ['id' => 42, 'type' => 'private']]]);
        $connect->handle(['message' => ['text' => '/id@Medalbumin_bot', 'from' => ['id' => 42], 'chat' => ['id' => -100999, 'type' => 'supergroup']]]);
        // Other group chatter is ignored.
        $connect->handle(['message' => ['text' => 'hello', 'from' => ['id' => 42], 'chat' => ['id' => -100999, 'type' => 'supergroup']]]);

        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '42' && str_contains($r['text'], 'Your chat ID is <code>42</code>'));
        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '-100999' && str_contains($r['text'], 'group’s chat ID'));
        Http::assertSentCount(2);
    }

    public function test_errors_reach_the_super_admin_once_with_private_details_masked(): void
    {
        config(['services.telegram.bot_token' => '123:abc', 'services.telegram.error_chat_id' => '1698935775']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $log = new Logger('test', [new TelegramErrorHandler]);

        $log->error('Verification email failed', ['email' => 'abebe.kebede@example.com']);
        $log->error('Verification email failed', ['email' => 'abebe.kebede@example.com']);   // same error: not sent again
        $log->warning('Only a warning');                                                     // below error: not sent
        $log->critical('Queue down', ['exception' => new \RuntimeException('Database gone away')]);

        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => (string) $r['chat_id'] === '1698935775' && str_contains($r['text'], 'Verification email failed')
            && str_contains($r['text'], 'ab•••@example.com') && ! str_contains($r['text'], 'abebe.kebede'));
        Http::assertSent(fn ($r) => str_contains($r['text'], 'RuntimeException') && str_contains($r['text'], 'Database gone away'));
    }

    public function test_error_alerts_never_break_the_app(): void
    {
        config(['services.telegram.bot_token' => '123:abc', 'services.telegram.error_chat_id' => '1']);
        Http::fake(fn () => throw new \RuntimeException('Telegram unreachable'));

        (new Logger('test', [new TelegramErrorHandler]))->error('Something broke');
        Log::channel('telegram')->error('Another thing broke');

        $this->assertTrue(true);
    }
}
