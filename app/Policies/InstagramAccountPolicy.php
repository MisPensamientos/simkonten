<?php

namespace App\Policies;

use App\Models\InstagramAccount;
use App\Models\User;

/**
 * ACC-02: Otorisasi dasar untuk akun Instagram.
 *
 * Mengikuti pattern policy yang sudah ada di repository (lihat `ContentPolicy`):
 * setiap aksi memeriksa `is_active` dan role, tanpa membuat sistem role baru.
 *
 * Perbedaannya dengan `ContentPolicy`: `ContentPolicy` memberi seluruh admin
 * aktif akses ke semua konten, sedangkan akun Instagram adalah milik pribadi
 * seorang user. Karena itu setiap aksi terhadap satu akun juga memeriksa
 * kepemilikan (`user_id`), sesuai ACC-02 §6 — connected account tidak boleh
 * dipakai silang tanpa authorization.
 */
class InstagramAccountPolicy
{
    /**
     * Melihat daftar akun Instagram.
     */
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    /**
     * Melihat satu akun Instagram (hanya miliknya sendiri).
     */
    public function view(User $user, InstagramAccount $account): bool
    {
        return $user->is_active && $user->isAdmin() && $this->owns($user, $account);
    }

    /**
     * Membuat pemetaan akun Instagram.
     */
    public function create(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    /**
     * Mengubah akun Instagram, termasuk pemetaan koneksi saat reconnect
     * (hanya miliknya sendiri).
     */
    public function update(User $user, InstagramAccount $account): bool
    {
        return $user->is_active && $user->isAdmin() && $this->owns($user, $account);
    }

    /**
     * Menghapus akun Instagram (hanya miliknya sendiri).
     */
    public function delete(User $user, InstagramAccount $account): bool
    {
        return $user->is_active && $user->isAdmin() && $this->owns($user, $account);
    }

    /**
     * Akun dimiliki oleh user yang sedang diperiksa.
     */
    private function owns(User $user, InstagramAccount $account): bool
    {
        return $account->user_id === $user->id;
    }
}
