<?php

namespace App\Services\Content;

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use Illuminate\Database\Eloquent\Collection;

/**
 * Shared read queries for the user's contents, schedules, and Instagram accounts.
 *
 * Dashboard, Content, Analytics, and Schedule all compose their views from these same three
 * collections, so centralizing the query shapes prevents drift across pages.
 */
final class UserWorkspaceQuery
{
    /**
     * @return Collection<int, Content>
     */
    public function contents(int $userId, bool $readyOrPublishedOnly = false): Collection
    {
        $query = Content::query()
            ->where('user_id', $userId);

        if ($readyOrPublishedOnly) {
            $query->where(function ($builder): void {
                $builder->where('status', 'Published')
                    ->orWhereNotNull('draft_ready_at');
            });
        }

        return $query
            ->with(['versions', 'targets'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, Schedule>
     */
    public function publications(int $userId): Collection
    {
        return Schedule::query()
            ->where('user_id', $userId)
            ->with(['latestAttempt'])
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @return Collection<int, InstagramAccount>
     */
    public function accounts(int $userId): Collection
    {
        return InstagramAccount::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();
    }
}
