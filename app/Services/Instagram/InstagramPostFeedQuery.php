<?php

namespace App\Services\Instagram;

use App\Models\InstagramPost;
use Illuminate\Support\Collection;

/**
 * Shared Instagram reference post feed for Create and Batch so both views always show the same
 * 20 posts per province in the same order.
 */
final class InstagramPostFeedQuery
{
    /**
     * @param  array<int, string>  $provinces
     * @return Collection<int, InstagramPost>
     */
    public function forProvinces(array $provinces): Collection
    {
        $provinces = array_values(array_unique(array_filter(
            $provinces,
            static fn (mixed $province): bool => is_string($province) && trim($province) !== '',
        )));

        if ($provinces === []) {
            return collect();
        }

        $rows = InstagramPost::query()
            ->whereIn('location', $provinces)
            ->orderByDesc('likes')
            ->orderByDesc('published_at')
            ->get();

        return $rows
            ->groupBy('location')
            ->flatMap(static fn (Collection $group): Collection => $group->take(PostRefresher::KEEP))
            ->values();
    }

    public static function displaySource(InstagramPost $post): string
    {
        $handle = ltrim(trim((string) ($post->owner_username ?? '')), '@');

        return $handle !== '' ? '@'.$handle : 'Instagram';
    }
}
