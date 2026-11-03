<?php

namespace App\Policies;

use App\Models\InstagramAccount;
use App\Models\User;

/** Same rule as content: another user's account answers 404 before the policy is consulted. */
class InstagramAccountPolicy
{
    public function view(User $user, InstagramAccount $account): bool
    {
        return (int) $user->id === (int) $account->user_id;
    }

    public function update(User $user, InstagramAccount $account): bool
    {
        return (int) $user->id === (int) $account->user_id;
    }

    public function delete(User $user, InstagramAccount $account): bool
    {
        return (int) $user->id === (int) $account->user_id;
    }
}
