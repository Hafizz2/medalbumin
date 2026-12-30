<?php

namespace App\Services;

use App\Models\WebPushSubscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Browser push for the web app (Chrome, Edge, Firefox, Safari 16+, and iPhone/iPad
 * once the web app is added to the Home Screen). Signed with VAPID keys
 * from `php artisan medalbumin:vapid-keys`.
 */
class WebPushService
{
    public function isConfigured(): bool
    {
        return (bool) (config('services.webpush.public_key') && config('services.webpush.private_key'));
    }

    /**
     * @param  Collection<int, WebPushSubscription>  $subscriptions
     * @return int pushes accepted
     */
    public function send(Collection $subscriptions, array $payload): int
    {
        if (! $this->isConfigured() || $subscriptions->isEmpty()) {
            return 0;
        }
        try {
            $push = new WebPush(['VAPID' => [
                'subject' => config('services.webpush.subject'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ]], ['TTL' => 86400, 'urgency' => 'normal']);
            $push->setReuseVAPIDHeaders(true);

            foreach ($subscriptions as $sub) {
                $push->queueNotification(Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'publicKey' => $sub->public_key,
                    'authToken' => $sub->auth_token,
                    'contentEncoding' => 'aes128gcm',
                ]), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            $ok = 0;
            foreach ($push->flush() as $report) {
                $endpoint = $report->getEndpoint();
                if ($report->isSuccess()) {
                    $ok++;
                    WebPushSubscription::query()->where('endpoint_hash', WebPushSubscription::hashOf($endpoint))->update(['last_used_at' => now()]);
                } elseif ($report->isSubscriptionExpired()) {
                    // The browser unsubscribed or the student cleared site data: stop sending there.
                    WebPushSubscription::query()->where('endpoint_hash', WebPushSubscription::hashOf($endpoint))->delete();
                } else {
                    Log::info('Web push refused', ['reason' => $report->getReason()]);
                }
            }

            return $ok;
        } catch (Throwable $e) {
            Log::warning('Web push failed: '.$e->getMessage());

            return 0;
        }
    }
}
