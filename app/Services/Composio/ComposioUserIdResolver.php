<?php

namespace App\Services\Composio;

use App\Models\InstagramAccount;
use App\Models\User;

/**
 * One simedia user is one Composio user.
 *
 * The value has to be identical when the connection is created and when a tool is executed:
 * Composio refuses an execution whose user does not own the connected account.
 */
class ComposioUserIdResolver
{
    public function forUser(User $user): string
    {
        return (string) $user->id;
    }

    public function forAccount(InstagramAccount $account): ?string
    {
        return $account->user === null ? null : $this->forUser($account->user);
    }
}
