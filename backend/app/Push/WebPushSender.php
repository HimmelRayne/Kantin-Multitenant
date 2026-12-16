<?php

namespace App\Push;

use App\Contracts\PushSender;
use App\Models\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Pengirim Web Push memakai minishlink/web-push dan kunci VAPID.
 */
class WebPushSender implements PushSender
{
    private ?WebPush $client = null;

    public function send(PushSubscription $subscription, array $payload): PushResult
    {
        $config = config('kantin.push');
        if (blank($config['public_key']) || blank($config['private_key'])) {
            return PushResult::failed('Kunci VAPID belum diatur (php artisan kantin:vapid).');
        }

        try {
            $this->client ??= new WebPush([
                'VAPID' => [
                    'subject' => $config['subject'],
                    'publicKey' => $config['public_key'],
                    'privateKey' => $config['private_key'],
                ],
            ], ['TTL' => 3600], 10);

            $report = $this->client->sendOneNotification(
                Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                    'contentEncoding' => $subscription->content_encoding,
                ]),
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            );
        } catch (Throwable $e) {
            return PushResult::failed($e->getMessage());
        }

        return $report->isSuccess()
            ? PushResult::ok()
            : PushResult::failed($report->getReason(), $report->isSubscriptionExpired());
    }
}
