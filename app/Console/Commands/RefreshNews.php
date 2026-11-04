<?php

namespace App\Console\Commands;

use App\Models\NewsItem;
use App\Services\News\NarasiSitemapParser;
use App\Services\News\NewsFetcher;
use App\Services\News\NewsSourceNormalizer;
use Illuminate\Console\Command;

/**
 * Refresh the news rows from the publishers' own feeds.
 *
 * This is the PHP counterpart of `npm run news:refresh` in `narvia-v1-fe`. It replaces that
 * pipeline's JSON fixture with database rows, and keeps the same rules: articles only, two per
 * publisher, deduplicated by canonical URL. A publisher that answers with nothing leaves its
 * previous rows alone, so a bad day at one outlet never empties the strip.
 */
class RefreshNews extends Command
{
    protected $signature = 'news:refresh
        {--limit=8 : Items kept per feed}
        {--location= : Refresh one feed key only}
        {--dry-run : Report what would be written without writing}';

    protected $description = 'Fetch publisher feeds and store the normalised articles';

    public function handle(NewsFetcher $fetcher, NewsSourceNormalizer $normalizer, NarasiSitemapParser $narasi): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $only = $this->option('location');
        $dryRun = (bool) $this->option('dry-run');

        $feeds = collect(config('news.feeds'))
            ->filter(fn (array $feed): bool => ! is_string($only) || $only === '' || $feed['key'] === $only)
            ->values();

        if ($feeds->isEmpty()) {
            $this->error("Unknown location: {$only}");

            return self::FAILURE;
        }

        // Fetched once per run: every feed draws from the same publishers.
        $publisherCandidates = $this->publisherCandidates($fetcher);
        $sitemap = $fetcher->fetch((string) config('news.narasi_sitemap'));
        $narasiEntries = $sitemap === null ? [] : $narasi->parse($sitemap);

        $stored = 0;

        foreach ($feeds as $feed) {
            $candidates = $publisherCandidates;

            foreach ($this->narasiCandidates($narasiEntries, $feed) as $candidate) {
                $candidates[] = $candidate;
            }

            $result = $normalizer->normalize($candidates, $feed, $limit, (int) config('news.max_per_source', 2));

            if ($result['items'] === []) {
                $this->warn("{$feed['label']}: no valid items, previous rows kept");

                continue;
            }

            if (! $dryRun) {
                foreach ($result['items'] as $item) {
                    NewsItem::query()->updateOrCreate(
                        ['url' => $item['url']],
                        [
                            'scope' => $item['scope'],
                            'location_id' => $item['location_id'],
                            'source' => $item['source'],
                            'title' => $item['title'],
                            'summary' => $item['summary'],
                            'image_url' => $item['image_url'],
                            'published_at' => $item['published_at'],
                            'category' => $item['category'],
                            'is_breaking' => $item['is_breaking'],
                        ]
                    );
                }
            }

            $stored += count($result['items']);
            $this->line(sprintf(
                '%s: %d items, %d duplicates, %d rejected',
                $feed['label'],
                count($result['items']),
                $result['duplicate_count'],
                count($result['rejected']),
            ));
        }

        if ($stored === 0) {
            $this->error('No feed returned valid items; nothing was written.');

            return self::FAILURE;
        }

        $this->info($dryRun ? "Dry run: {$stored} items ready." : "Stored {$stored} items.");

        return self::SUCCESS;
    }

    /**
     * Candidates from every configured publisher, in one pass.
     *
     * @return array<int, array<string, mixed>>
     */
    private function publisherCandidates(NewsFetcher $fetcher): array
    {
        $candidates = [];

        foreach ((array) config('news.sources', []) as $url) {
            $body = $fetcher->fetch((string) $url);

            if ($body === null) {
                continue;
            }

            try {
                foreach ($fetcher->candidates($body) as $candidate) {
                    $candidates[] = $candidate;
                }
            } catch (\Throwable) {
                // A publisher answering with something that is not a feed is skipped, not fatal.
                continue;
            }
        }

        return $candidates;
    }

    /**
     * Narasi entries as candidates, filtered to the city a local feed covers.
     *
     * @param  array<int, array{title: string, url: string, published_at: string}>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function narasiCandidates(array $entries, array $feed): array
    {
        if ($entries === []) {
            return [];
        }

        $needle = $feed['scope'] === 'national' ? null : strtolower((string) $feed['keyword']);
        $selected = [];

        foreach ($entries as $entry) {
            if ($needle !== null
                && ! str_contains(strtolower($entry['title']), $needle)
                && ! str_contains(strtolower($entry['url']), $needle)) {
                continue;
            }

            $selected[] = [
                'title' => $entry['title'],
                'url' => $entry['url'],
                'date' => $entry['published_at'],
                'snippet' => $entry['title'],
                'imageUrl' => null,
            ];

            if (count($selected) >= 3) {
                break;
            }
        }

        return $selected;
    }
}
