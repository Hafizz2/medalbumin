<?php

namespace App\Services\Telegram;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Links a MedAlbumin account to the student's Telegram so the bot can reach them
 * (payment link, order updates, account notices) even if they signed up by email.
 * The student opens t.me/<bot>?start=<token>, Telegram sends "/start <token>" to our
 * webhook, and the chat is linked. Tokens are single-use and last 30 minutes.
 */
class TelegramConnect
{
    public function __construct(private readonly TelegramBot $bot, private readonly TelegramLogin $login) {}

    public function isAvailable(): bool
    {
        return $this->bot->isConfigured() && $this->login->botUsername() !== '';
    }

    public function linkFor(User $user): ?string
    {
        if (! $this->isAvailable()) {
            return null;
        }
        $token = Str::random(32);
        Cache::put('tg-connect:'.$token, $user->id, now()->addMinutes(30));

        return 'https://t.me/'.$this->login->botUsername().'?start='.$token;
    }

    /** The secret Telegram sends back in X-Telegram-Bot-Api-Secret-Token. */
    public static function webhookSecret(): string
    {
        return substr(hash('sha256', 'medalbumin-webhook|'.config('services.telegram.bot_token')), 0, 48);
    }

    /** Handles one update from Telegram. */
    public function handle(array $update): void
    {
        $msg = $update['message'] ?? null;
        $from = $msg['from'] ?? null;
        $chat = $msg['chat'] ?? null;
        if (! $msg || ! $from || ! empty($from['is_bot'])) {
            return;
        }
        $text = trim((string) ($msg['text'] ?? ''));

        // "/id" tells a person or a group its chat ID, for Admin → Payment orders → Telegram alerts
        // and TELEGRAM_ERROR_CHAT_ID. Works in private chats and in groups the bot was added to.
        if (preg_match('/^\/id(?:@\w+)?$/', $text) && isset($chat['id'])) {
            $where = ($chat['type'] ?? '') === 'private' ? 'Your chat ID' : 'This group’s chat ID';
            $this->bot->send((string) $chat['id'], "{$where} is <code>".TelegramBot::e((string) $chat['id'])."</code>\n\nGive it to the MedAlbumin admin to get payment alerts here.");

            return;
        }
        if (($chat['type'] ?? '') !== 'private') {
            return;
        }
        $tgId = (string) $from['id'];
        $app = url('/app');

        if (preg_match('/^\/start(?:@\w+)?\s+([A-Za-z0-9]{32})$/', $text, $m)) {
            $this->connect($m[1], $tgId, $from['username'] ?? null);

            return;
        }

        $linked = User::query()->where('telegram_id', $tgId)->first();
        if (str_starts_with($text, '/start')) {
            $this->bot->send($tgId, $linked
                ? '👋 <b>Welcome back, '.TelegramBot::e($linked->shortName()).'</b>'."\n\nYour MedAlbumin account is connected. You will get your account updates here."
                : "👋 <b>Welcome to MedAlbumin</b>\n\nQuestions, notes and past exams for residents, medical students and high school students in Ethiopia.\n\nSign in with Telegram in the app or on the web app, or connect Telegram from your profile, to get your account updates here.",
                ['Open MedAlbumin', $app]);

            return;
        }

        $this->bot->send($tgId, "I send your MedAlbumin account updates here. For help, write to our support team.",
            ['Contact support', (string) config('services.support.telegram')]);
    }

    private function connect(string $token, string $tgId, ?string $username): void
    {
        $userId = Cache::pull('tg-connect:'.$token);
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user || $user->is_guest) {
            $this->bot->send($tgId, 'This connect link has expired. Open MedAlbumin → Profile and tap “Connect Telegram” again.');

            return;
        }
        $other = User::withTrashed()->where('telegram_id', $tgId)->where('id', '!=', $user->id)->first();
        if ($other) {
            $this->bot->send($tgId, 'This Telegram account is already linked to another MedAlbumin account. Sign in with Telegram to use that account, or contact support.');

            return;
        }
        $user->forceFill(['telegram_id' => $tgId, 'telegram_username' => $username ? substr($username, 0, 64) : $user->telegram_username])->save();
        activity()->performedOn($user)->causedBy($user)->log('Connected Telegram');
        $this->bot->send($tgId, '✅ <b>Telegram connected</b>'."\n\nHi ".TelegramBot::e($user->shortName()).', you will now get your MedAlbumin account updates here.', ['Open MedAlbumin', url('/app')]);
    }
}
