<?php

namespace App\Policies;

use App\Models\ActivityLog;
use App\Models\User;

class ActivityLogPolicy
{
    /**
     * Audit trail global merupakan fungsi administratif.
     */
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    /**
     * Tidak ada detail route pada modul ini; policy tetap membatasi akses
     * apabila record digunakan di luar daftar global.
     */
    public function view(User $user, ActivityLog $activityLog): bool
    {
        return $user->is_active && $user->isAdmin();
    }
}
