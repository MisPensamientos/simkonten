<?php

namespace App\Policies;

use App\Models\PushSubscription;
use App\Models\User;

class PushSubscriptionPolicy
{
    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function delete(User $user, PushSubscription $subscription): bool
    {
        return $user->is_active && $user->id === $subscription->user_id;
    }
}
