<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\User;
use App\Services\ContentAccess;
use App\Services\Payments\PayLink;
use App\Services\Telegram\PaymentAlerts;
use App\Services\Telegram\TelegramBot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Telegram versions of the payment emails, for accounts without an email, plus the
 * admin-group alert. The message is built when it is sent, so a signed link's
 * 7 days start then. Sent by the bot outside the apps (App Store 3.1.1 / Play Payments).
 */
class SendTelegramMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    /** @param string $kind welcome | reminder | new_link | approved | rejected | admin_submitted */
    public function __construct(public string $kind, public int $userId, public ?int $orderId = null) {}

    public function handle(TelegramBot $bot, ContentAccess $access): void
    {
        $user = User::query()->find($this->userId);
        $order = $this->orderId ? Order::query()->with(['user', 'method'])->find($this->orderId) : null;
        if (! $user) {
            return;
        }
        $e = fn ($s) => TelegramBot::e($s);
        $name = $e($user->shortName());
        $days = PayLink::DAYS;

        if ($this->kind === 'admin_submitted') {
            $chats = PaymentAlerts::chatIds();
            if (! $chats || ! $order) {
                return;
            }
            $contact = $order->user?->email ?: ($order->user?->phone ?: ($order->user?->telegram_username ? '@'.$order->user->telegram_username : '—'));
            $text = "🧾 <b>New payment to review</b> · <code>{$e($order->code)}</code>\n"
                ."{$e($order->user?->name ?: 'Student')} · {$e($contact)}\n"
                ."<b>{$e(number_format((float) $order->amount, 2).' '.$order->currency)}</b> by {$e($order->method?->name)}\n"
                .($order->transaction_number ? "Transaction: <code>{$e($order->transaction_number)}</code>\n" : '')
                .($order->screenshot_path ? "Screenshot attached on the review page.\n" : '')
                ."\nConfirm the money is in the account first.";
            foreach ($chats as $chat) {
                // One chat failing (left the group, blocked the bot) must not stop the others.
                $bot->send($chat, $text, ['Open review page', route('admin.orders', ['status' => 'pending_review', 'q' => $order->code])]);
            }

            return;
        }

        if ($user->is_guest || $user->trashed() || ! $user->telegram_id) {
            return;
        }

        [$text, $button] = match ($this->kind) {
            'welcome' => ["👋 <b>Welcome to MedAlbumin, {$name}</b>\n\nYour free account is ready, with {$access->freeQuestionLimit()} free questions to practise. When you want every question, past paper and note, you can get full access on our website.\n\nThe link below is personal and works for {$days} days.", ['Open my payment page', PayLink::for($user)]],
            'reminder' => ["🎉 <b>You finished your free questions</b>\n\nWell done, {$name}. Full access opens every question, past paper and note, on your phone and on your computer.\n\nThe link below is personal and works for {$days} days.", ['Open my payment page', PayLink::for($user)]],
            'new_link' => ["🔗 <b>Your payment link</b>\n\nHere is a fresh link to your MedAlbumin payment page. It works for {$days} days.", ['Open my payment page', PayLink::for($user)]],
            'approved' => ["✅ <b>Your full access is active</b>\n\nThanks, {$name}. Every question, past paper and note is now open in the app and on the web app"
                .($user->activeSubscription?->ends_at ? ', until '.$e($user->activeSubscription->ends_at->format('j M Y')) : '').'.', null],
            'rejected' => ["⚠️ <b>We couldn’t confirm your payment</b>".($order ? " <code>{$e($order->code)}</code>" : '')."\n\n<b>Reason:</b> {$e($order?->reject_reason)}\n\nYou can correct the details and send them again. If the money already left your account, send the receipt to our support team.", ['Fix and resend', PayLink::for($user)]],
            default => [null, null],
        };
        if ($text) {
            $bot->send($user->telegram_id, $text, $button);
        }
    }
}
