<?php

namespace App\Console\Commands;

use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Services\News\NewsFetcher;
use App\Services\News\NewsSourceNormalizer;
use App\Support\Provinces;
use Illuminate\Console\Command;

/**
 * Refresh the news rows from the publishers' own feeds.
 *
 * This is the PHP counterpart of `npm run news:refresh` in `narvia-v1-fe`. It replaces that
 * pipeline's JSON fixture with database rows, and keeps the same rules: articles only, two per
 * publisher, deduplicated by canonical URL. A publisher that answers with nothing leaves its
 * previous rows alone, so a bad day at one outlet never empties the strip.
 *
 * The local edition follows the accounts: one edition per province a connected account publishes
 * from, carved out of the same national feeds by the words in `config/regions.php`. A province no
 * account has chosen is not refreshed, which is what keeps the picker's Lokal list from offering
 * stories nobody can publish.
 */
class RefreshNews extends Command
{
    protected $signature = 'news:refresh
        {--limit=8 : Items kept per edition}
        {--location= : Refresh one edition key only}
        {--dry-run : Report what would be written without writing}';

    protected $description = 'Fetch publisher feeds and store the normalised articles';

    public function handle(NewsFetcher $fetcher, NewsSourceNormalizer $normalizer): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $only = $this->option('location');
        $dryRun = (bool) $this->option('dry-run');

        $editions = collect($this->editions())
            ->filter(fn (array $edition): bool => ! is_string($only) || $only === '' || $edition['key'] === $only)
            ->values();

        if ($editions->isEmpty()) {
            $this->error("Unknown edition: {$only}");

            return self::FAILURE;
        }

        // The national edition and the local editions never share a source. The national edition
        // reads the national publishers; a local edition reads only its province's own desk. Mixing
        // them is what put the gold price and the rupiah on a province's list: those stories arrive
        // through the national wire, not through the province.
        $national = $this->publisherCandidates($fetcher);
        $stored = 0;

        foreach ($editions as $edition) {
            $candidates = $edition['scope'] === 'local'
                ? $this->provinceCandidates($fetcher, $edition)
                : $national;

            if ($candidates === []) {
                $this->warn("{$edition['label']}: no source answered, previous rows kept");

                continue;
            }

            // A local edition is one desk, so the per-publisher cap does not apply: it exists to
            // stop one outlet filling a mixed national strip, and here there is nothing to mix.
            $cap = $edition['scope'] === 'local'
                ? $limit
                : (int) config('news.max_per_source', 2);

            $result = $normalizer->normalize($candidates, $edition, $limit, $cap);
            if ($result['items'] === []) {
                $this->warn("{$edition['label']}: no valid items, previous rows kept");

                continue;
            }

            if (! $dryRun) {
                // The edition is replaced, not merged: an article that no longer qualifies (it left
                // the feed, or the keyword rule tightened) must disappear rather than linger from an
                // earlier run. A feed that answered nothing never reaches here, so its rows stay.
                NewsItem::query()
                    ->where('scope', $edition['scope'])
                    ->where('location_id', $edition['location_id'])
                    ->delete();

                foreach ($result['items'] as $item) {
                    // The identity is the article within its edition: the same story is filed once
                    // as national and once in the province that names it, and both are wanted.
                    NewsItem::query()->updateOrCreate(
                        [
                            'url' => $item['url'],
                            'scope' => $item['scope'],
                            'location_id' => $item['location_id'],
                        ],
                        [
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
                $edition['label'],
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
     * The national edition plus one local edition per province an account publishes from.
     *
     * @return array<int, array<string, mixed>>
     */
    private function editions(): array
    {
        $editions = [(array) config('news.national')];

        $provinces = InstagramAccount::query()
            ->whereNotNull('location')
            ->where('location', '<>', '')
            ->distinct()
            ->orderBy('location')
            ->pluck('location');

        foreach ($provinces as $province) {
            $name = (string) $province;
            $keywords = Provinces::keywordsFor($name);

            // A province outside the catalogue cannot be matched to anything, so it gets no edition
            // rather than an edition that would keep every national story.
            if ($keywords === []) {
                continue;
            }

            $editions[] = [
                'key' => 'loc-'.$name,
                'scope' => 'local',
                'location_id' => $this->locationIdFor($name),
                'label' => $name,
                'category' => $name,
                'keywords' => $keywords,
                'feed' => Provinces::feedFor($name),
            ];
        }

        return $editions;
    }

    private function locationIdFor(string $name): string
    {
        foreach (Provinces::all() as $province) {
            if ($province['name'] === $name) {
                return $province['id'];
            }
        }

        return 'loc-'.$name;
    }

    /**
     * Candidates for one province, from that province's own desk only.
     *
     * The national wire is deliberately not merged in. A province with no desk of its own gets no
     * local edition rather than a list of national stories under a province's name.
     *
     * @param  array<string, mixed>  $edition
     * @return array<int, array<string, mixed>>
     */
    private function provinceCandidates(NewsFetcher $fetcher, array $edition): array
    {
        $feed = $edition['feed'] ?? null;

        if (! is_string($feed) || $feed === '') {
            return [];
        }

        return $this->publisherCandidates($fetcher, [$feed]);
    }

    /**
     * Candidates from the configured publishers, or from the given URLs.
     *
     * @param  list<string>|null  $urls
     * @return array<int, array<string, mixed>>
     */
    private function publisherCandidates(NewsFetcher $fetcher, ?array $urls = null): array
    {
        $candidates = [];

        foreach ($urls ?? (array) config('news.sources', []) as $url) {
            if (! $this->isAllowedFeed((string) $url)) {
                continue;
            }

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
     * Whether a feed URL points at a publisher the app is willing to call.
     *
     * The province feeds come from `config/regions.php`, so this is what keeps a typo there — or a
     * future edit — from turning the refresh into a request to an arbitrary host.
     */
    private function isAllowedFeed(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);
        $allowed = array_merge(
            (array) config('news.feed_hosts', []),
            array_map(
                static fn (string $source): string => (string) parse_url($source, PHP_URL_HOST),
                array_values((array) config('news.sources', [])),
            ),
        );

        foreach ($allowed as $suffix) {
            $suffix = strtolower(ltrim((string) $suffix, '.'));

            if ($suffix !== '' && ($host === $suffix || str_ends_with($host, '.'.$suffix))) {
                return true;
            }
        }

        return false;
    }
}
