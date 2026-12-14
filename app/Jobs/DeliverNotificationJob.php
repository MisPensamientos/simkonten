<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Services\EmailNotificationService;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(
        public readonly int $notificationId,
    ) {}

    public function handle(WebPushService $webPush, EmailNotificationService $emailService): void
    {
        $notification = Notification::query()
            ->with(['user', 'content'])
            ->find($this->notificationId);

        if (! $notification) {
            return;
        }

        $webPush->deliver($notification);
        $emailService->deliver($notification);
    }
}
