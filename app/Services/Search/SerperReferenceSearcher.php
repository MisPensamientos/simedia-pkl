<?php

namespace App\Services\Search;

use App\Services\News\NewsFetcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Searches Google News and social platforms via Serper.dev for the Search module.
 *
 * Articles are prioritized first (`/news`), while social platforms use Google Web Search
 * (`/search`) scoped by `site:` filters. Results are cached per `(platform, keyword)` to conserve
 * provider credits.
 */
final class SerperReferenceSearcher
{
    public const PLATFORMS = [
        'all',
        'articles',
        'instagram',
        'tiktok',
        'x',
        'facebook',
        'threads',
    ];

    /** @var array<string, string> */
    private const SOCIAL_DOMAINS = [
        'instagram' => 'instagram.com',
        'tiktok' => 'tiktok.com',
        'x' => 'x.com',
        'facebook' => 'facebook.com',
        'threads' => 'threads.net',
    ];

    /** @var list<string> */
    private const VIDEO_PLATFORMS = [
        'instagram',
        'tiktok',
        'facebook',
    ];

    public function __construct(private readonly ?NewsFetcher $fetcher = null) {}

    public function isConfigured(): bool
    {
        $key = config('services.serper.api_key');

        return is_string($key) && trim($key) !== '';
    }

    /**
     * @return array{items: list<array<string, mixed>>, cached: bool}
     */
    public function search(string $keyword, string $platform = 'articles'): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Search API (SERPER_API_KEY) is not configured on this server.');
        }

        $normalizedKeyword = trim((string) preg_replace('/\s+/u', ' ', $keyword));
        $normalizedPlatform = in_array($platform, self::PLATFORMS, true) ? $platform : 'all';
        $cacheKey = 'serper-ref-search:v5:'.sha1($normalizedPlatform.'|'.mb_strtolower($normalizedKeyword));
        $ttlMinutes = max(1, (int) config('services.serper.cache_minutes', 60));

        /** @var list<array<string, mixed>>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return ['items' => $cached, 'cached' => true];
        }

        $items = match ($normalizedPlatform) {
            'articles' => $this->searchNews($normalizedKeyword, 20),
            'all' => $this->searchAll($normalizedKeyword),
            default => $this->searchSocial($normalizedKeyword, $normalizedPlatform, 10),
        };

        Cache::put($cacheKey, $items, now()->addMinutes($ttlMinutes));

        return ['items' => $items, 'cached' => false];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchAll(string $keyword): array
    {
        $articles = $this->searchNews($keyword, 12);

        $videoDomains = array_map(
            static fn (string $platform): string => 'site:'.self::SOCIAL_DOMAINS[$platform],
            self::VIDEO_PLATFORMS,
        );
        $social = [];

        try {
            $social = $this->searchVideos('('.implode(' OR ', $videoDomains).") {$keyword}", null, 10);
        } catch (RuntimeException) {
            // Fall back to organic web search below.
        }

        if ($social === []) {
            $siteFilter = implode(' OR ', array_map(
                static fn (string $domain): string => "site:{$domain}",
                array_values(self::SOCIAL_DOMAINS),
            ));
            $social = $this->searchOrganic("({$siteFilter}) {$keyword}", null, 10);
        }

        $merged = [];
        $seen = [];

        foreach ([...$articles, ...$social] as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url === '' || isset($seen[$url])) {
                continue;
            }

            $seen[$url] = true;
            $merged[] = $item;
        }

        return $merged;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchNews(string $keyword, int $num): array
    {
        $payload = $this->post('/news', [
            'q' => $keyword,
            'gl' => (string) config('services.serper.country', 'id'),
            'hl' => (string) config('services.serper.language', 'id'),
            'num' => $num,
        ]);

        $entries = is_array($payload['news'] ?? null) ? $payload['news'] : [];
        $items = [];
        $seen = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $url = $this->cleanUrl($entry['link'] ?? null);
            $title = trim((string) ($entry['title'] ?? ''));

            if ($url === null || $title === '' || isset($seen[$url]) || $this->isGoogleRedirect($url)) {
                continue;
            }

            $seen[$url] = true;
            $source = trim((string) ($entry['source'] ?? '')) ?: $this->hostLabel($url);
            $items[] = [
                'id' => substr(sha1($url), 0, 16),
                'title' => $title,
                'snippet' => trim((string) ($entry['snippet'] ?? '')),
                'source' => $source,
                'url' => $url,
                'image_url' => $this->cleanUrl($entry['imageUrl'] ?? null),
                'published_at' => trim((string) ($entry['date'] ?? '')) ?: null,
                'platform' => 'article',
            ];
        }

        return $this->enrichArticleImages($items);
    }

    /**
     * Replace low-resolution Google News thumbnails with the publisher's own og:image / JSON-LD
     * cover in one concurrent pass. Failures gracefully keep the Serper thumbnail.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function enrichArticleImages(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $fetcher = $this->fetcher ?? app(NewsFetcher::class);
        $urls = array_values(array_map(
            static fn (array $item): string => (string) ($item['url'] ?? ''),
            $items,
        ));
        $bodies = $fetcher->fetchMany($urls, 6);

        foreach ($items as $index => $item) {
            $url = (string) ($item['url'] ?? '');
            $html = $bodies[$url] ?? null;

            if (! is_string($html) || $html === '') {
                continue;
            }

            $meta = $fetcher->articleMeta($html);
            $highRes = $this->cleanUrl($meta['imageUrl'] ?? null);

            if ($highRes !== null) {
                $items[$index]['image_url'] = $highRes;
            }
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchSocial(string $keyword, string $platform, int $num): array
    {
        $domain = self::SOCIAL_DOMAINS[$platform] ?? null;

        if ($domain === null) {
            return [];
        }

        if (in_array($platform, self::VIDEO_PLATFORMS, true)) {
            try {
                $videos = $this->searchVideos("site:{$domain} {$keyword}", $platform, $num);

                if ($videos !== []) {
                    return $videos;
                }
            } catch (RuntimeException) {
                // Fall back to organic web search if `/videos` is unavailable or returns an error.
            }
        }

        return $this->searchOrganic("site:{$domain} {$keyword}", $platform, $num);
    }

    /**
     * Searches Serper's `/videos` endpoint which returns Google-hosted thumbnails directly for
     * TikTok, YouTube, Instagram, and Facebook posts.
     *
     * @return list<array<string, mixed>>
     */
    private function searchVideos(string $query, ?string $forcedPlatform, int $num): array
    {
        $payload = $this->post('/videos', [
            'q' => $query,
            'gl' => (string) config('services.serper.country', 'id'),
            'hl' => (string) config('services.serper.language', 'id'),
            'num' => $num,
        ]);

        $entries = is_array($payload['videos'] ?? null) ? $payload['videos'] : [];
        $items = [];
        $seen = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $url = $this->cleanUrl($entry['link'] ?? null);
            $title = trim((string) ($entry['title'] ?? ''));

            if ($url === null || $title === '' || isset($seen[$url]) || $this->isGoogleRedirect($url)) {
                continue;
            }

            $seen[$url] = true;
            $platform = $forcedPlatform ?? $this->detectPlatform($url);
            $channel = trim((string) ($entry['channel'] ?? ''));
            $source = $channel !== '' ? $channel : $this->sourceForUrl($url, $platform);

            $items[] = [
                'id' => substr(sha1($url), 0, 16),
                'title' => $title,
                'snippet' => trim((string) ($entry['snippet'] ?? '')),
                'source' => $source,
                'url' => $url,
                'image_url' => $this->cleanUrl($entry['imageUrl'] ?? $entry['thumbnailUrl'] ?? null),
                'published_at' => trim((string) ($entry['date'] ?? '')) ?: null,
                'platform' => $platform,
            ];
        }

        return $this->enrichSocialImages($items);
    }

    private function isGoogleRedirect(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        return str_contains($host, 'google.') && str_starts_with($path, '/goto');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchOrganic(string $query, ?string $forcedPlatform, int $num): array
    {
        $payload = $this->post('/search', [
            'q' => $query,
            'gl' => (string) config('services.serper.country', 'id'),
            'hl' => (string) config('services.serper.language', 'id'),
            'num' => $num,
        ]);

        $entries = is_array($payload['organic'] ?? null) ? $payload['organic'] : [];
        $items = [];
        $seen = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $url = $this->cleanUrl($entry['link'] ?? null);
            $title = trim((string) ($entry['title'] ?? ''));

            if ($url === null || $title === '' || isset($seen[$url]) || $this->isGoogleRedirect($url)) {
                continue;
            }

            $seen[$url] = true;
            $platform = $forcedPlatform ?? $this->detectPlatform($url);

            $items[] = [
                'id' => substr(sha1($url), 0, 16),
                'title' => $title,
                'snippet' => trim((string) ($entry['snippet'] ?? '')),
                'source' => $this->sourceForUrl($url, $platform),
                'url' => $url,
                'image_url' => $this->cleanUrl($entry['imageUrl'] ?? $entry['thumbnailUrl'] ?? null),
                'published_at' => trim((string) ($entry['date'] ?? '')) ?: null,
                'platform' => $platform,
            ];
        }

        return $this->enrichSocialImages($items);
    }

    /**
     * Best-effort thumbnail enrichment for social results: instant YouTube ID thumbnails,
     * concurrent TikTok oEmbed lookups, and short-timeout og:image extraction for other URLs.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function enrichSocialImages(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $tiktokIndexes = [];
        $ogIndexes = [];

        foreach ($items as $index => $item) {
            if (is_string($item['image_url'] ?? null) && $item['image_url'] !== '') {
                continue;
            }

            $url = (string) ($item['url'] ?? '');
            $platform = (string) ($item['platform'] ?? '');

            if ($platform === 'tiktok') {
                $tiktokIndexes[$index] = $url;

                continue;
            }

            if ($url !== '') {
                $ogIndexes[$index] = $url;
            }
        }

        if ($tiktokIndexes !== []) {
            $responses = Http::pool(function (Pool $pool) use ($tiktokIndexes): void {
                foreach ($tiktokIndexes as $index => $url) {
                    $pool->as((string) $index)
                        ->acceptJson()
                        ->timeout(4)
                        ->get('https://www.tiktok.com/oembed', ['url' => $url]);
                }
            });

            foreach ($tiktokIndexes as $index => $url) {
                $response = $responses[(string) $index] ?? null;

                if ($response instanceof Response && $response->successful()) {
                    $thumb = $this->cleanUrl($response->json('thumbnail_url'));

                    if ($thumb !== null) {
                        $items[$index]['image_url'] = $thumb;
                    }
                }
            }
        }

        if ($ogIndexes !== []) {
            $fetcher = $this->fetcher ?? app(NewsFetcher::class);
            $bodies = $fetcher->fetchMany(array_values($ogIndexes), 4);

            foreach ($ogIndexes as $index => $url) {
                $html = $bodies[$url] ?? null;

                if (! is_string($html) || $html === '') {
                    continue;
                }

                $meta = $fetcher->articleMeta($html);
                $thumb = $this->cleanUrl($meta['imageUrl'] ?? null);

                if ($thumb !== null && ! $this->isGenericSocialAsset($thumb)) {
                    $items[$index]['image_url'] = $thumb;
                }
            }
        }

        return $items;
    }

    private function isGenericSocialAsset(string $url): bool
    {
        $lower = strtolower($url);

        foreach (['static.cdninstagram.com', 'rsrc.php', 'static.xx.fbcdn.net', 'abs.twimg.com', 'favicon', 'apple-touch-icon'] as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        $baseUrl = rtrim((string) config('services.serper.base_url', 'https://google.serper.dev'), '/');
        $apiKey = trim((string) config('services.serper.api_key'));
        $timeout = max(5, (int) config('services.serper.timeout', 15));

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => $apiKey,
                'Content-Type' => 'application/json',
            ])
                ->acceptJson()
                ->timeout($timeout)
                ->post($baseUrl.$path, $body);
        } catch (ConnectionException) {
            throw new RuntimeException('The search provider could not be reached.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('The search API key was rejected by Serper.');
        }

        if ($response->status() === 429) {
            throw new RuntimeException('The search provider rate limit was reached. Try again shortly.');
        }

        if (! $response->successful()) {
            $detail = trim((string) ($response->json('message') ?? ''));
            $suffix = $detail !== '' ? " ({$detail})" : '';

            throw new RuntimeException('The search provider returned HTTP '.$response->status().$suffix.'.');
        }

        $decoded = $response->json();

        return is_array($decoded) ? $decoded : [];
    }

    private function cleanUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $trimmed : null;
    }

    private function detectPlatform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^(?:www|m|mobile)\./', '', $host) ?? $host;

        foreach (self::SOCIAL_DOMAINS as $platform => $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $platform;
            }
        }

        if ($host === 'twitter.com' || str_ends_with($host, '.twitter.com')) {
            return 'x';
        }

        if ($host === 'youtu.be') {
            return 'youtube';
        }

        return 'article';
    }

    private function sourceForUrl(string $url, string $platform): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $first = explode('/', $path)[0] ?? '';

        if ($platform === 'instagram' && $first !== '' && ! in_array(strtolower($first), ['p', 'reel', 'reels', 'tv', 'explore', 'stories'], true)) {
            return '@'.ltrim($first, '@');
        }

        if (in_array($platform, ['tiktok', 'threads'], true) && str_starts_with($first, '@')) {
            return $first;
        }

        if ($platform === 'x' && $first !== '' && ! in_array(strtolower($first), ['i', 'search', 'hashtag', 'home'], true)) {
            return '@'.ltrim($first, '@');
        }

        return $this->hostLabel($url);
    }

    private function hostLabel(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^(?:www|m|mobile)\./', '', $host) ?? $host;

        return $host !== '' ? ucfirst($host) : 'Web';
    }
}
