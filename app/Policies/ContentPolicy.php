<?php

namespace App\Policies;

use App\Models\Content;
use App\Models\User;

/**
 * Content authorisation.
 *
 * Cross-owner access answers 404, never 403: the response must not prove that someone else's row
 * exists. Route binding already scopes the query to the owner, so this policy is the explicit
 * second layer the controllers call.
 */
class ContentPolicy
{
    public function view(User $user, Content $content): bool
    {
        return (int) $user->id === (int) $content->user_id;
    }

    public function update(User $user, Content $content): bool
    {
        return (int) $user->id === (int) $content->user_id;
    }

    public function delete(User $user, Content $content): bool
    {
        return (int) $user->id === (int) $content->user_id;
    }
}
