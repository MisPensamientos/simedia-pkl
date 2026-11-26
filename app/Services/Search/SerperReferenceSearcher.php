<?php

namespace App\Services\Search;

use App\Services\News\NewsFetcher;
use Illuminate\Http\Client\ConnectionException;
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
        'articles',
        'all',
        'instagram',
        'tiktok',
        'x',
        'youtube',
        'facebook',
        'threads',
    ];

    /** @var array<string, string> */
    private const SOCIAL_DOMAINS = [
        'instagram' => 'instagram.com',
        'tiktok' => 'tiktok.com',
        'x' => 'x.com',
        'youtube' => 'youtube.com',
        'facebook' => 'facebook.com',
        'threads' => 'threads.net',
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
        $normalizedPlatform = in_array($platform, self::PLATFORMS, true) ? $platform : 'articles';
        $cacheKey = 'serper-ref-search:v2:'.sha1($normalizedPlatform.'|'.mb_strtolower($normalizedKeyword));
        $ttlMinutes = max(1, (int) config('services.serper.cache_minutes', 60));

        /** @var list<array<string, mixed>>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return ['items' => $cached, 'cached' => true];
        }

        $items = match ($normalizedPlatform) {
            'articles' => $this->searchNews($normalizedKeyword, 20),
            'all' => $this->searchAll($normalizedKeyword),
            default => $this->searchSocial($normalizedKeyword, $normalizedPlatform, 15),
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

        $siteFilter = implode(' OR ', array_map(
            static fn (string $domain): string => "site:{$domain}",
            array_values(self::SOCIAL_DOMAINS),
        ));
        $social = $this->searchOrganic("({$siteFilter}) {$keyword}", null, 10);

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

            if ($url === null || $title === '' || isset($seen[$url])) {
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

        return $this->searchOrganic("site:{$domain} {$keyword}", $platform, $num);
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

            if ($url === null || $title === '' || isset($seen[$url])) {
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

        return $items;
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
            throw new RuntimeException('The search provider returned HTTP '.$response->status().'.');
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
