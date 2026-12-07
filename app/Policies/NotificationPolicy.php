<?php

namespace App\Policies;

use App\Models\Notification;
use App\Models\User;

class NotificationPolicy
{
    /**
     * Melihat daftar notifikasi milik pengguna terautentikasi.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Melihat detail notifikasi.
     * Hanya pemilik notifikasi yang berhak melihat. Admin tidak otomatis bypass.
     */
    public function view(User $user, Notification $notification): bool
    {
        return $user->id === $notification->user_id;
    }

    /**
     * Menandai notifikasi sebagai sudah dibaca (read).
     * Hanya pemilik notifikasi yang berhak menandai. Admin tidak otomatis bypass.
     */
    public function markAsRead(User $user, Notification $notification): bool
    {
        return $user->id === $notification->user_id;
    }
}
