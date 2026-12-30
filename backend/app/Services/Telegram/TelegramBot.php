<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Messages from the MedAlbumin bot (Bot API sendMessage).
 *
 * Students who sign in with Telegram allow the bot to message them
 * (scope telegram:bot_access), so Telegram-only accounts, which have no email,
 * get their payment link and order updates here. The admin group
 * (TELEGRAM_ADMIN_CHAT_ID) gets a message for every new payment to review.
 *
 * Setup: @BotFather → the login bot → API Token → TELEGRAM_BOT_TOKEN.
 */
class TelegramBot
{
    public function isConfigured(): bool
    {
        return (bool) config('services.telegram.bot_token');
    }

    /**
     * Sends a message. $button = [label, https url]. Returns false when Telegram
     * refuses (e.g. the student blocked the bot); that is logged, not thrown.
     */
    public function send(string|int $chatId, string $html, ?array $button = null): bool
    {
        if (! $this->isConfigured() || ! $chatId) {
            return false;
        }
        $payload = [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ];
        if ($button) {
            $payload['reply_markup'] = ['inline_keyboard' => [[['text' => $button[0], 'url' => $button[1]]]]];
        }

        try {
            $response = Http::acceptJson()->timeout(15)
                ->post('https://api.telegram.org/bot'.config('services.telegram.bot_token').'/sendMessage', $payload);
        } catch (Throwable $e) {
            Log::warning('Telegram message failed', ['chat' => $chatId, 'error' => $e->getMessage()]);

            return false;
        }
        if (! $response->json('ok')) {
            Log::info('Telegram message refused', ['chat' => $chatId, 'error' => $response->json('description')]);

            return false;
        }

        return true;
    }

    /** Escapes text for parse_mode HTML. */
    public static function e(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
