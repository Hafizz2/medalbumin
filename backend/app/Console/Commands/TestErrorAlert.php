<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Sends a test error so the super admin can check TELEGRAM_ERROR_CHAT_ID works. */
class TestErrorAlert extends Command
{
    protected $signature = 'medalbumin:test-error-alert';

    protected $description = 'Send a test error alert to TELEGRAM_ERROR_CHAT_ID';

    public function handle(): int
    {
        if (! config('services.telegram.bot_token') || ! config('services.telegram.error_chat_id')) {
            $this->error('Set TELEGRAM_BOT_TOKEN and TELEGRAM_ERROR_CHAT_ID in .env, then run php artisan config:cache.');

            return self::FAILURE;
        }
        Log::channel('telegram')->error('Test alert: server errors will arrive in this chat. ('.now()->format('H:i:s').')');
        $this->info('Sent. Check Telegram. Nothing arrived? Press Start on the bot first, and check the chat id with /id.');

        return self::SUCCESS;
    }
}
