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
        private readonly KompasIndexReader $kompas,
        private readonly ProvinceNewsCollector $provinces,
    ) {}

    /**
     * Refresh every edition, or one when `$only` names its key.
     *
     * `$provinces` narrows the local editions further: the endpoint passes the caller's own, so one
     * operator's refresh never pulls another operator's province.
     *
     * @param  list<string>|null  $provinces
     * @return array{stored: int, created: int, lines: list<string>, warnings: list<string>}
     */
    public function refresh(?string $only = null, bool $dryRun = false, int $limit = 20, ?array $provinces = null): array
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
        $created = 0;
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

            $result = $this->normalizer->normalize($candidates, $edition, $limit);

            if ($edition['scope'] === 'local') {
                $result = $this->mergeLocal($edition, $result, $limit);
            }

            if ($result['items'] === []) {
                $warnings[] = "{$edition['label']}: no valid items, previous rows kept";

                continue;
            }

            $counts = $result['source_counts'];
            $total = count($result['items']);
            $share = $counts === [] ? 1 : max($counts) / $total;
            $existing = NewsItem::query()
                ->where('scope', $edition['scope'])
                ->where('location_id', $edition['location_id'])
                ->count();

            // A national edition needs the full limit from at least two publishers, with no publisher
            // above half. Otherwise the previous complete set stays; a partial run must not replace
            // twenty good cards with six from one outlet.
            if ($edition['scope'] === 'national' && $existing > 0 && (
                $total < $limit
                || count($counts) < (int) config('news.min_sources', 2)
                || $share > 0.5
            )) {
                $warnings[] = sprintf(
                    '%s: only %d items from %d sources (max share %.0f%%); previous rows kept',
                    $edition['label'],
                    $total,
                    count($counts),
                    $share * 100,
                );

                continue;
            }

            $editionCreated = 0;

            if (! $dryRun) {
                $editionCreated = $this->write($edition, $result['items']);
            }

            $created += $editionCreated;
            $stored += count($result['items']);

            if (! $dryRun && $edition['scope'] === 'local' && $editionCreated === 0) {
                $warnings[] = "{$edition['label']}: no new local articles; the previous rows are still shown.";
            }
            $lines[] = sprintf(
                '%s: %d items, %d duplicates, %d rejected',
                $edition['label'],
                count($result['items']),
                $result['duplicate_count'],
                count($result['rejected']),
            );
        }

        return ['stored' => $stored, 'created' => $created, 'lines' => $lines, 'warnings' => $warnings];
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
     * Keep the newest local rows and add the fresh ones, so a refresh replaces the oldest card
     * instead of wiping the whole edition. Only the last `local_max_age_days` are eligible.
     *
     * @param  array<string, mixed>  $edition
     * @param  array{items: array<int, array<string, mixed>>, source_counts: array<string, int>}  $result
     * @return array{items: array<int, array<string, mixed>>, source_counts: array<string, int>}
     */
    private function mergeLocal(array $edition, array $result, int $limit): array
    {
        $cutoff = now()->subDays((int) config('news.local_max_age_days', 3));
        $combined = [];

        // The three-day window limits what a refresh may *fetch*. Rows already stored stay until a
        // newer card replaces them, so a quiet run does not shrink the edition.
        $existing = NewsItem::query()
            ->where('scope', $edition['scope'])
            ->where('location_id', $edition['location_id'])
            ->get();

        foreach ($existing as $row) {
            $combined[$row->url] = [
                'scope' => $row->scope,
                'location_id' => $row->location_id,
                'source' => $row->source,
                'title' => $row->title,
                'summary' => $row->summary ?? '',
                'image_url' => $row->image_url,
                'url' => $row->url,
                'published_at' => $row->published_at?->toIso8601String() ?? now()->toIso8601String(),
                'category' => $row->category,
                'is_breaking' => (bool) $row->is_breaking,
            ];
        }

        foreach ($result['items'] as $item) {
            if (strtotime((string) $item['published_at']) < $cutoff->getTimestamp()) {
                continue;
            }

            // New wins at the same URL; the old row is only kept to fill the edition.
            $combined[$item['url']] = $item;
        }

        $picked = $this->normalizer->pickBalanced(array_values($combined), $limit);

        return [
            'items' => $picked['items'],
            'source_counts' => $picked['source_counts'],
            'rejected' => $result['rejected'] ?? [],
            'duplicate_count' => $result['duplicate_count'] ?? 0,
        ];
    }

    /**
     * The edition is replaced, not merged: an article that no longer qualifies must disappear rather
     * than linger from an earlier run. A feed that answered nothing never reaches here, so its rows
     * stay.
     *
     * @param  array<string, mixed>  $edition
     * @param  array<int, array<string, mixed>>  $items
     */
    private function write(array $edition, array $items): int
    {
        $existingUrls = NewsItem::query()
            ->where('scope', $edition['scope'])
            ->where('location_id', $edition['location_id'])
            ->pluck('url')
            ->all();

        NewsItem::query()
            ->where('scope', $edition['scope'])
            ->where('location_id', $edition['location_id'])
            ->delete();

        $created = 0;

        foreach ($items as $item) {
            // The identity is the article within its edition: the same story is filed once as
            // national and once in the province that names it, and both are wanted.
            if (! in_array($item['url'], $existingUrls, true)) {
                $created++;
            }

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

        return $created;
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
        return $this->provinces->candidates(
            (string) $edition['label'],
            is_array($edition['keywords'] ?? null) ? $edition['keywords'] : [],
        );
    }

    /**
     * Candidates from the configured publishers, or from the given URLs.
     *
     * @param  list<string>|null  $urls
     * @return array<int, array<string, mixed>>
     */
    private function publisherCandidates(NewsFetcher $fetcher, ?array $sources = null): array
    {
        $candidates = [];
        $sources ??= (array) config('news.sources', []);

        foreach ($sources as $definition) {
            if (is_string($definition)) {
                $definition = ['kind' => 'rss', 'url' => $definition];
            }

            if (! is_array($definition)) {
                continue;
            }

            $kind = (string) ($definition['kind'] ?? 'rss');
            $url = (string) ($definition['url'] ?? '');

            if ($kind === 'kompas-index') {
                try {
                    foreach ($this->kompas->candidates() as $candidate) {
                        $candidates[] = $candidate;
                    }
                } catch (\Throwable) {
                    // A blocked index is one silent source, not a failed refresh.
                }

                continue;
            }

            if ($url === '' || ! self::isAllowedFeed($url)) {
                continue;
            }

            try {
                $body = $fetcher->fetch($url);
            } catch (\Throwable) {
                // A blocked host is one silent source, not a failed refresh.
                continue;
            }

            if ($body === null) {
                continue;
            }

            try {
                $parsed = $kind === 'sitemap'
                    ? $fetcher->sitemapCandidates($body)
                    : $fetcher->candidates($body);

                foreach ($parsed as $candidate) {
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
                static fn (array $source): string => (string) parse_url((string) ($source['url'] ?? ''), PHP_URL_HOST),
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
