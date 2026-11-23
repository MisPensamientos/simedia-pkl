<?php

namespace App\Services\Composio;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * One simedia user is one Composio user.
 *
 * The value has to be identical when the connection is created and when a tool is executed:
 * Composio refuses an execution whose user does not own the connected account. Storing the
 * identifier in `users.composio_user_id` keeps it stable across database rebuilds and hosting
 * migrations; existing rows are backfilled with their legacy `(string) id` so active connections
 * remain valid after upgrading.
 */
class ComposioUserIdResolver
{
    public function forUser(User $user): string
    {
        if (is_string($user->composio_user_id) && $user->composio_user_id !== '') {
            return $user->composio_user_id;
        }

        $identifier = (string) Str::uuid();
        $user->forceFill(['composio_user_id' => $identifier])->save();

        return $identifier;
    }

    public function forAccount(InstagramAccount $account): ?string
    {
        return $account->user === null ? null : $this->forUser($account->user);
    }
}
