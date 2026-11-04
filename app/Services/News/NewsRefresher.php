<?php

namespace App\Services\News;

use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Support\Provinces;
use Illuminate\Support\Collection;

/**
 * Fetches the publisher feeds and writes them into `news_items`.
 *
 * Shared by `news:refresh` and the refresh button in the article picker, so both run the same rules:
 * the national edition reads the national publishers, a local edition reads only its province's own
 * desk, and the two never share a source. A local edition is carved out of the same wire by the
 * place names in `config/regions.php`.
 *
 * Which local editions exist follows the accounts: one per province a connected account publishes
 * from. A province no account has chosen is not refreshed, which keeps the picker's Lokal list to
 * stories somebody can actually publish.
 */
final class NewsRefresher
{
    public function __construct(
        private readonly NewsFetcher $fetcher,
        private readonly NewsSourceNormalizer $normalizer,
    ) {}

    /**
     * Refresh every edition, or one when `$only` names its key.
     *
     * `$provinces` narrows the local editions further: the endpoint passes the caller's own, so one
     * operator's refresh never pulls another operator's province.
     *
     * @param  list<string>|null  $provinces
     * @return array{stored: int, lines: list<string>, warnings: list<string>}
     */
    public function refresh(?string $only = null, bool $dryRun = false, int $limit = 8, ?array $provinces = null): array
    {
        $limit = max(1, $limit);

        $editions = collect($this->editions($provinces))
            ->filter(fn (array $edition): bool => ! is_string($only) || $only === '' || $edition['key'] === $only)
            ->values();

        if ($editions->isEmpty()) {
            throw new \InvalidArgumentException("Unknown edition: {$only}");
        }

        // The national wire is read once per run; a local edition reads its own desk instead.
        $national = $this->publisherCandidates($this->fetcher);
        $stored = 0;
        $lines = [];
        $warnings = [];

        foreach ($editions as $edition) {
            $candidates = $edition['scope'] === 'local'
                ? $this->provinceCandidates($edition)
                : $national;

            if ($candidates === []) {
                $warnings[] = "{$edition['label']}: no source answered, previous rows kept";

                continue;
            }

            // A local edition is one desk, so the per-publisher cap does not apply: it exists to
            // stop one outlet filling a mixed national strip, and here there is nothing to mix.
            $cap = $edition['scope'] === 'local' ? $limit : (int) config('news.max_per_source', 2);

            $result = $this->normalizer->normalize($candidates, $edition, $limit, $cap);

            if ($result['items'] === []) {
                $warnings[] = "{$edition['label']}: no valid items, previous rows kept";

                continue;
            }

            if (! $dryRun) {
                $this->write($edition, $result['items']);
            }

            $stored += count($result['items']);
            $lines[] = sprintf(
                '%s: %d items, %d duplicates, %d rejected',
                $edition['label'],
                count($result['items']),
                $result['duplicate_count'],
                count($result['rejected']),
            );
        }

        return ['stored' => $stored, 'lines' => $lines, 'warnings' => $warnings];
    }

    /**
     * The national edition plus one local edition per province an account publishes from.
     *
     * @param  list<string>|null  $provinces
     * @return array<int, array<string, mixed>>
     */
    private function editions(?array $provinces): array
    {
        $editions = [(array) config('news.national')];

        $chosen = $provinces === null
            ? $this->provincesWithAccounts()
            : collect($provinces)->filter(fn ($name): bool => is_string($name) && $name !== '');

        foreach ($chosen as $province) {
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

    /**
     * @return Collection<int, string>
     */
    private function provincesWithAccounts(): Collection
    {
        return InstagramAccount::query()
            ->whereNotNull('location')
            ->where('location', '<>', '')
            ->distinct()
            ->orderBy('location')
            ->pluck('location');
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
     * The edition is replaced, not merged: an article that no longer qualifies must disappear rather
     * than linger from an earlier run. A feed that answered nothing never reaches here, so its rows
     * stay.
     *
     * @param  array<string, mixed>  $edition
     * @param  array<int, array<string, mixed>>  $items
     */
    private function write(array $edition, array $items): void
    {
        NewsItem::query()
            ->where('scope', $edition['scope'])
            ->where('location_id', $edition['location_id'])
            ->delete();

        foreach ($items as $item) {
            // The identity is the article within its edition: the same story is filed once as
            // national and once in the province that names it, and both are wanted.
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

    /**
     * Candidates for one province, from that province's own desk only.
     *
     * The national wire is deliberately not merged in. A province with no desk of its own gets no
     * local edition rather than a list of national stories under a province's name.
     *
     * @param  array<string, mixed>  $edition
     * @return array<int, array<string, mixed>>
     */
    private function provinceCandidates(array $edition): array
    {
        $feed = $edition['feed'] ?? null;

        if (! is_string($feed) || $feed === '') {
            return [];
        }

        return $this->publisherCandidates($this->fetcher, [$feed]);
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
            if (! self::isAllowedFeed((string) $url)) {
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
    public static function isAllowedFeed(string $url): bool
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
