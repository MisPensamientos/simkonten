<?php

namespace App\Services;

use App\Mail\ContentNotificationMail;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmailNotificationService
{
    public function deliver(Notification $notification): void
    {
        $recipient = $notification->user;
        if (! $recipient || empty($recipient->email)) {
            return;
        }

        try {
            Mail::to($recipient->email)->send(
                new ContentNotificationMail(
                    notification: $notification,
                    content: $notification->content,
                    recipient: $recipient,
                )
            );
        } catch (\Throwable $exception) {
            Log::warning('Email notification delivery failed.', [
                'notification_id' => $notification->id,
                'recipient_id' => $recipient->id,
                'recipient_email' => $recipient->email,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
