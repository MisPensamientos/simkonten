<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Melihat daftar pengguna.
     */
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    /**
     * Melihat detail pengguna.
     */
    public function view(User $user, User $model): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    /**
     * Menambahkan pengguna baru.
     */
    public function create(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    /**
     * Mengubah data pengguna.
     */
    public function update(User $user, User $model): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    /**
     * Menghapus pengguna.
     * Admin tidak boleh menghapus akunnya sendiri.
     */
    public function delete(User $user, User $model): bool
    {
        return $user->is_active && $user->isAdmin() && $user->id !== $model->id;
    }
}
