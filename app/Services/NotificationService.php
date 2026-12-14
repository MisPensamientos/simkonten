<?php

namespace App\Services;

use App\Jobs\DeliverNotificationJob;
use App\Models\Content;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NotificationService
{
    public function __construct(
        private readonly WebPushService $webPush,
        private readonly EmailNotificationService $emailService,
    ) {}

    /**
     * Membuat dan menyimpan record notifikasi baru ke database.
     *
     * Catatan Arsitektur:
     * - Tidak memicu scheduler atau external push/email.
     * - Tidak mengubah status atau data pada entitas Content.
     * - Normal notification creation: duplicate prevention belum diterapkan di level schema tabel notifications.
     */
    public function send(
        User|int $user,
        string $title,
        string $message,
        string $type,
        ?int $contentId = null
    ): Notification {
        $userId = $user instanceof User ? $user->id : (int) $user;

        // Verifikasi keberadaan user
        $userModel = User::query()->find($userId);
        if (! $userModel) {
            throw new InvalidArgumentException("User dengan ID {$userId} tidak ditemukan.");
        }

        // Verifikasi content_id jika disediakan
        if ($contentId !== null) {
            $contentExists = Content::query()->where('id', $contentId)->exists();
            if (! $contentExists) {
                throw new InvalidArgumentException("Content dengan ID {$contentId} tidak ditemukan.");
            }
        }

        $notification = Notification::create([
            'user_id' => $userId,
            'content_id' => $contentId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'read_at' => null,
            'created_at' => now(),
        ]);

        $dispatchDelivery = function () use ($notification): void {
            DeliverNotificationJob::dispatch($notification->id);
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($dispatchDelivery);
        } else {
            $dispatchDelivery();
        }

        return $notification;
    }
}
