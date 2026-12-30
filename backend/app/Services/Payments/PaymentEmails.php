<?php

namespace App\Services\Payments;

use App\Jobs\SendTelegramMessage;
use App\Mail\PaymentLinkMail;
use App\Models\User;
use App\Services\ContentAccess;
use App\Services\Telegram\TelegramBot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The two messages that carry the payment-page link. They go out by email, or by
 * the Telegram bot for accounts that only have Telegram — always outside the apps,
 * through the queue, and each at most once per student.
 */
class PaymentEmails
{
    public function __construct(private readonly ContentAccess $access, private readonly TelegramBot $bot) {}

    /** Right after a real account is created (email + password, Telegram, or Apple with an email). */
    public function afterSignup(User $user): void
    {
        if (! $this->eligible($user)) {
            return;
        }
        // Atomic: two requests at once still send one message.
        if (User::query()->whereKey($user->id)->whereNull('pay_link_sent_at')->update(['pay_link_sent_at' => now()]) === 1) {
            $this->sendLink($user, 'welcome');
        }
    }

    /**
     * Once, after the student has answered every question of their free set,
     * unless they already sent a payment.
     */
    public function afterAnswer(int $userId): void
    {
        $user = User::query()->find($userId);
        if (! $user || $user->free_done_reminded_at || ! $this->eligible($user) || $this->access->tier($user) !== 'free') {
            return;
        }
        if ($user->orders()->whereNotNull('submitted_at')->exists()) {
            return;
        }
        if ($this->access->freeLeft($user) !== 0 || $this->access->allowedIds($user)?->isEmpty()) {
            return;
        }
        if (User::query()->whereKey($user->id)->whereNull('free_done_reminded_at')->update(['free_done_reminded_at' => now()]) === 1) {
            DB::afterCommit(fn () => $this->sendLink($user, 'reminder'));
        }
    }

    /** By email, and on Telegram too when the account is linked to it. */
    public function sendLink(User $user, string $purpose): void
    {
        if ($user->email) {
            Mail::to($user->email)->send(new PaymentLinkMail($user, $purpose));
        }
        if ($user->telegram_id && $this->bot->isConfigured()) {
            SendTelegramMessage::dispatch($purpose, $user->id);
        }
    }

    /** Can this student be reached outside the app? */
    public function reachable(User $user): bool
    {
        return (bool) ($user->email || ($user->telegram_id && $this->bot->isConfigured()));
    }

    private function eligible(User $user): bool
    {
        return $this->reachable($user) && ! $user->is_guest && ! $user->is_staff && ! $user->isSuspended();
    }
}
