<?php

namespace App\Services\News;

use App\Models\NewsItem;
use App\Support\Provinces;
use Illuminate\Support\Collection;

/**
 * Builds the combined national + local news feed for a set of account provinces.
 *
 * Shared by Create and Batch so both modules present the exact same feed window and ordering.
 */
final class NewsFeedQuery
{
    /**
     * @param  array<int, string|null>  $provinces
     * @return Collection<int, NewsItem>
     */
    public function forProvinces(array $provinces, int $perScopeLimit = 20): Collection
    {
        $locationIds = Provinces::idsForNames($provinces);
        $national = NewsItem::query()
            ->where('scope', 'national')
            ->orderByDesc('published_at')
            ->limit($perScopeLimit)
            ->get();

        $local = $locationIds === []
            ? collect()
            : NewsItem::query()
                ->where('scope', 'local')
                ->whereIn('location_id', $locationIds)
                ->orderByDesc('published_at')
                ->get()
                ->groupBy('location_id')
                ->flatMap(fn (Collection $items): Collection => $items->take($perScopeLimit));

        return $national->concat($local)->sortByDesc('published_at')->values();
    }
}
