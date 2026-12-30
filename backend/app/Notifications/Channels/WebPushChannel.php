<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Models\WebPushSubscription;
use App\Notifications\AppNotification;
use App\Services\WebPushService;
use App\Support\NotificationText;

/** The same notifications as the phone push, shown by the browser for the web app. */
class WebPushChannel
{
    public function __construct(
        private readonly WebPushService $push,
        private readonly NotificationText $text,
    ) {}

    public function send(User $notifiable, AppNotification $notification): void
    {
        $subs = WebPushSubscription::query()->where('user_id', $notifiable->id)->get();
        if ($subs->isEmpty()) {
            return;
        }
        $payload = $notification->toArray($notifiable);
        [$title, $body] = $this->text->render($notifiable->app_locale, $payload);

        $this->push->send($subs, [
            'title' => $title,
            'body' => $body,
            'type' => $payload['type'],
            'tag' => $payload['type'],
            'url' => self::urlFor($payload['type']),
        ]);
    }

    /** Where a tap opens the web app. */
    public static function urlFor(string $type): string
    {
        return match (AppNotification::category($type)) {
            'exams' => '/app/papers',
            'content' => '/app/study',
            default => '/app',
        };
    }
}
