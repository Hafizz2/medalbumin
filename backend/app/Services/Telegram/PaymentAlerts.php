<?php

namespace App\Services\Telegram;

use App\Models\Setting;

/**
 * Who gets a Telegram message for each new payment to review: the chats added in
 * Admin → Payment orders → Telegram alerts, plus TELEGRAM_ADMIN_CHAT_ID from .env.
 * A chat is a person (they press Start on the bot first) or a group the bot is in.
 * Anyone can get their chat ID by sending /id to the bot (or /id in the group).
 */
class PaymentAlerts
{
    public const SETTING = 'payment_telegram_chats';

    /** Chat IDs are numbers (groups start with -100); public channels may use @name. */
    public const CHAT_ID_RULE = '/^(-?\d{3,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/';

    /** @return list<array{chat_id:string,label:string}> the chats added in admin */
    public static function saved(): array
    {
        $rows = Setting::get(self::SETTING, []);

        return array_values(array_filter(array_map(
            fn ($r) => is_array($r) && ! empty($r['chat_id']) ? ['chat_id' => (string) $r['chat_id'], 'label' => (string) ($r['label'] ?? '')] : null,
            is_array($rows) ? $rows : []
        )));
    }

    /** @param list<array{chat_id:string,label:string}> $rows */
    public static function save(array $rows): void
    {
        Setting::put(self::SETTING, array_values($rows));
    }

    /** @return list<string> every chat to alert, without duplicates */
    public static function chatIds(): array
    {
        $ids = array_column(self::saved(), 'chat_id');
        if ($env = config('services.telegram.admin_chat_id')) {
            $ids[] = (string) $env;
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
