<?php

namespace App\Services;

use App\Contracts\PushTransport;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;

class WebPushService
{
    public function __construct(private readonly PushTransport $transport) {}

    public function deliver(Notification $notification): void
    {
        if (! $this->isConfigured()) {
            Log::notice('Web Push delivery skipped because VAPID is not configured.');

            return;
        }

        try {
            $payload = json_encode([
                'title' => $notification->title,
                'message' => $notification->message,
                'type' => $notification->type,
                'notification_id' => $notification->id,
                'url' => route('admin.notifications.index', [], false),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            Log::warning('Web Push payload could not be encoded.', ['notification_id' => $notification->id]);

            return;
        }

        $recipient = $notification->user;
        if (! $recipient) {
            return;
        }

        foreach ($recipient->pushSubscriptions()->get() as $subscription) {
            try {
                $result = $this->transport->send($subscription, $payload);

                if ($result->successful) {
                    continue;
                }

                if ($result->isPermanentFailure()) {
                    $subscription->delete();

                    continue;
                }

                Log::warning('Web Push delivery failed for a subscription.', [
                    'push_subscription_id' => $subscription->id,
                    'status_code' => $result->statusCode,
                ]);
            } catch (\Throwable $exception) {
                Log::warning('Web Push delivery raised an exception.', [
                    'push_subscription_id' => $subscription->id,
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    private function isConfigured(): bool
    {
        return filled(config('services.web_push.vapid_subject'))
            && filled(config('services.web_push.vapid_public_key'))
            && filled(config('services.web_push.vapid_private_key'));
    }
}
