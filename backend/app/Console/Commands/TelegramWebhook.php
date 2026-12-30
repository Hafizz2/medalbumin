<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramConnect;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** Points the bot at /webhooks/telegram-bot (run once on the server after setting TELEGRAM_BOT_TOKEN). */
class TelegramWebhook extends Command
{
    protected $signature = 'medalbumin:telegram-webhook {--remove : Stop sending updates to this site}';

    protected $description = 'Register (or remove) the Telegram bot webhook';

    public function handle(): int
    {
        $token = config('services.telegram.bot_token');
        if (! $token) {
            $this->error('Set TELEGRAM_BOT_TOKEN in .env first.');

            return self::FAILURE;
        }
        $api = 'https://api.telegram.org/bot'.$token;
        $res = $this->option('remove')
            ? Http::timeout(20)->post($api.'/deleteWebhook')
            : Http::timeout(20)->post($api.'/setWebhook', [
                'url' => route('webhooks.telegram-bot'),
                'secret_token' => TelegramConnect::webhookSecret(),
                'allowed_updates' => ['message'],
                'drop_pending_updates' => true,
            ]);
        if (! $res->json('ok')) {
            $this->error('Telegram said: '.($res->json('description') ?? $res->body()));

            return self::FAILURE;
        }
        $this->info($this->option('remove') ? 'Webhook removed.' : 'Webhook set to '.route('webhooks.telegram-bot'));
        // Short bot menu: /start
        Http::timeout(20)->post($api.'/setMyCommands', ['commands' => [['command' => 'start', 'description' => 'Open MedAlbumin and connect your account']]]);

        return self::SUCCESS;
    }
}
