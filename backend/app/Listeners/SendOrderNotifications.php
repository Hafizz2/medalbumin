<?php

namespace App\Listeners;

use App\Events\OrderApproved;
use App\Events\OrderRejected;
use App\Events\OrderSubmitted;
use App\Jobs\SendTelegramMessage;
use App\Mail\OrderApprovedMail;
use App\Mail\OrderRejectedMail;
use App\Mail\OrderSubmittedAdminMail;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\Telegram\TelegramBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Mail;

/**
 * Emails, Telegram messages and pushes for website orders. Runs on the queue, and
 * each mail / message / push is queued again on its own, so a slow mail server
 * never holds up the payment page or the admin's approve button.
 *
 * Inside the apps only "Your full access is active" is shown. Rejection reasons
 * and payment details go by email and, when the account is linked to Telegram, by
 * the bot as well: both outside the apps (App Store 3.1.1 / 3.1.3, Play Payments).
 */
class SendOrderNotifications implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private readonly TelegramBot $bot) {}

    public function submitted(OrderSubmitted $event): void
    {
        $order = $event->order->loadMissing(['user', 'method']);
        User::permission('approve payments')->where('is_staff', true)->whereNotNull('email')->get()
            ->each(fn (User $admin) => Mail::to($admin->email)->send(new OrderSubmittedAdminMail($order)));
        if ($this->bot->isConfigured() && \App\Services\Telegram\PaymentAlerts::chatIds()) {
            SendTelegramMessage::dispatch('admin_submitted', $order->user_id, $order->id);
        }
    }

    public function approved(OrderApproved $event): void
    {
        $order = $event->order->loadMissing(['user', 'subscription']);
        $user = $order->user;
        if (! $user || $user->trashed()) {
            return;
        }
        $until = $event->subscription->ends_at->format('j M Y');
        $user->notify(AppNotification::accessActive($until));
        if ($user->email) {
            Mail::to($user->email)->send(new OrderApprovedMail($order));
        }
        if ($user->telegram_id && $this->bot->isConfigured()) {
            SendTelegramMessage::dispatch('approved', $user->id, $order->id);
        }
    }

    public function rejected(OrderRejected $event): void
    {
        $order = $event->order->loadMissing('user');
        $user = $order->user;
        if (! $user || $user->trashed()) {
            return;
        }
        if ($user->email) {
            Mail::to($user->email)->send(new OrderRejectedMail($order));
        }
        if ($user->telegram_id && $this->bot->isConfigured()) {
            SendTelegramMessage::dispatch('rejected', $user->id, $order->id);
        }
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            OrderSubmitted::class => 'submitted',
            OrderApproved::class => 'approved',
            OrderRejected::class => 'rejected',
        ];
    }
}
