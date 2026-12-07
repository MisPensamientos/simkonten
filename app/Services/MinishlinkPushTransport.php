<?php

namespace App\Services;

use App\Contracts\PushTransport;
use App\Models\PushSubscription;
use App\ValueObjects\PushTransportResult;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class MinishlinkPushTransport implements PushTransport
{
    public function send(PushSubscription $subscription, string $payload): PushTransportResult
    {
        $webPush = new WebPush(
            auth: [
                'VAPID' => [
                    'subject' => config('services.web_push.vapid_subject'),
                    'publicKey' => config('services.web_push.vapid_public_key'),
                    'privateKey' => config('services.web_push.vapid_private_key'),
                ],
            ],
            defaultOptions: ['TTL' => 86400],
            client: new Client([
                'connect_timeout' => 3,
                'timeout' => 5,
            ]),
            requestFactory: new HttpFactory,
            streamFactory: new HttpFactory,
        );

        $report = $webPush->sendOneNotification(
            Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding ?: 'aes128gcm',
            ]),
            $payload,
        );

        return new PushTransportResult(
            successful: $report->isSuccess(),
            statusCode: $report->getResponse()?->getStatusCode(),
        );
    }
}
