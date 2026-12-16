<?php

namespace App\Services\Search;

use App\Services\Media\NewsMediaResolver;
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

    public function __construct(
        private readonly ?NewsFetcher $fetcher = null,
        private readonly ?KeenableClient $keenable = null,
        private readonly ?NewsMediaResolver $mediaResolver = null,
    ) {}

    public function isConfigured(): bool
    {
        return $this->activeProvider() !== null;
    }

    public function activeProvider(): ?string
    {
        $configured = strtolower(trim((string) config('services.search.provider', 'auto')));
        $keenableReady = ($this->keenable ?? app(KeenableClient::class))->isConfigured();
        $serperReady = $this->isSerperConfigured();

        return match ($configured) {
            'keenable' => $keenableReady ? 'keenable' : null,
            'serper' => $serperReady ? 'serper' : null,
            default => $keenableReady ? 'keenable' : ($serperReady ? 'serper' : null),
        };
    }

    private function isSerperConfigured(): bool
    {
        $key = config('services.serper.api_key');

        return is_string($key) && trim($key) !== '';
    }

    /**
     * @return array{items: list<array<string, mixed>>, cached: bool}
     */
    public function search(string $keyword, string $platform = 'articles'): array
    {
        $provider = $this->activeProvider();

        if ($provider === null) {
            $configured = strtolower(trim((string) config('services.search.provider', 'auto')));

            if ($configured === 'keenable') {
                throw new RuntimeException('Search API (KEENABLE_API_KEY) is not configured on this server.');
            }

            throw new RuntimeException('Search API (SERPER_API_KEY) is not configured on this server.');
        }

        $normalizedKeyword = trim((string) preg_replace('/\s+/u', ' ', $keyword));
        $normalizedPlatform = in_array($platform, self::PLATFORMS, true) ? $platform : 'all';
        $cacheKey = "ref-search:v6:{$provider}:".sha1($normalizedPlatform.'|'.mb_strtolower($normalizedKeyword));
        $ttlMinutes = max(
            1,
            (int) config(
                $provider === 'keenable' ? 'services.keenable.cache_minutes' : 'services.serper.cache_minutes',
                60,
            ),
        );

        /** @var list<array<string, mixed>>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return ['items' => $cached, 'cached' => true];
        }

        if ($provider === 'keenable') {
            $items = match ($normalizedPlatform) {
                'articles' => $this->searchKeenableArticles($normalizedKeyword, 15),
                'all' => $this->searchKeenableAll($normalizedKeyword),
                default => $this->searchKeenableSocial($normalizedKeyword, $normalizedPlatform, 10),
            };
        } else {
            $items = match ($normalizedPlatform) {
                'articles' => $this->searchNews($normalizedKeyword, 20),
                'all' => $this->searchAll($normalizedKeyword),
                default => $this->searchSocial($normalizedKeyword, $normalizedPlatform, 10),
            };
        }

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
     * Replace low-resolution thumbnails with high-resolution publisher photos via the 4-layer
     * NewsMediaResolver (WP-JSON raw featured media, HTML gallery + og:image, CDN upscaling,
     * and Keenable live batch fallback when configured).
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function enrichArticleImages(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $resolver = $this->mediaResolver ?? new NewsMediaResolver(
            $this->fetcher ?? app(NewsFetcher::class),
            $this->keenable ?? app(KeenableClient::class),
        );
        $urls = array_values(array_map(
            static fn (array $item): string => (string) ($item['url'] ?? ''),
            $items,
        ));
        $resolvedByUrl = $resolver->resolveBatch($urls);

        foreach ($items as $index => $item) {
            $url = (string) ($item['url'] ?? '');
            $images = $resolvedByUrl[$url] ?? [];

            if ($images !== []) {
                $items[$index]['image_url'] = $images[0];
                $items[$index]['image_urls'] = $images;
            } elseif (is_string($item['image_url'] ?? null) && $item['image_url'] !== '') {
                $items[$index]['image_url'] = $resolver->upscaleUrl($item['image_url']);
            }
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchKeenableAll(string $keyword): array
    {
        $articles = $this->searchKeenableArticles($keyword, 10);
        $social = [];

        foreach (['instagram', 'tiktok'] as $socialPlatform) {
            try {
                $social = [...$social, ...$this->searchKeenableSocial($keyword, $socialPlatform, 4)];
            } catch (RuntimeException) {
                // Keep articles even if a social site query fails.
            }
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
    private function searchKeenableArticles(string $keyword, int $maxResults): array
    {
        $client = $this->keenable ?? app(KeenableClient::class);
        $payload = $client->search($keyword, [
            'mode' => (string) config('services.keenable.search_mode', 'realtime'),
            'max_results' => $maxResults,
            'exclude_domains' => array_values(self::SOCIAL_DOMAINS),
            'snippet_max_length' => 500,
        ]);

        $entries = is_array($payload['results'] ?? null) ? $payload['results'] : [];
        $items = [];
        $seen = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $url = $this->cleanUrl($entry['url'] ?? null);
            $title = trim((string) ($entry['title'] ?? ''));

            if ($url === null || $title === '' || isset($seen[$url]) || $this->isGoogleRedirect($url)) {
                continue;
            }

            $seen[$url] = true;
            $rawSnippet = (string) ($entry['snippet'] ?? '');
            $description = trim((string) ($entry['description'] ?? ''));
            $snippet = $description !== '' ? $description : $this->cleanMarkdownSnippet($rawSnippet);
            $markdownImage = $this->firstMarkdownImage($rawSnippet);

            $items[] = [
                'id' => substr(sha1($url), 0, 16),
                'title' => $title,
                'snippet' => $snippet,
                'source' => $this->hostLabel($url),
                'url' => $url,
                'image_url' => $markdownImage,
                'published_at' => trim((string) ($entry['published_at'] ?? '')) ?: null,
                'platform' => 'article',
            ];
        }

        return $this->enrichArticleImages($items);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchKeenableSocial(string $keyword, string $platform, int $maxResults): array
    {
        $domain = self::SOCIAL_DOMAINS[$platform] ?? null;

        if ($domain === null) {
            return [];
        }

        $client = $this->keenable ?? app(KeenableClient::class);
        $payload = $client->search($keyword, [
            'mode' => 'pro',
            'site' => $domain,
            'max_results' => $maxResults,
            'snippet_max_length' => 400,
        ]);

        $entries = is_array($payload['results'] ?? null) ? $payload['results'] : [];
        $items = [];
        $seen = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $url = $this->cleanUrl($entry['url'] ?? null);
            $title = trim((string) ($entry['title'] ?? ''));

            if ($url === null || $title === '' || isset($seen[$url])) {
                continue;
            }

            $seen[$url] = true;
            $description = trim((string) ($entry['description'] ?? ''));
            $rawSnippet = (string) ($entry['snippet'] ?? '');
            $snippet = $description !== '' ? $description : $this->cleanMarkdownSnippet($rawSnippet);

            $items[] = [
                'id' => substr(sha1($url), 0, 16),
                'title' => $title,
                'snippet' => $snippet,
                'source' => $this->sourceForUrl($url, $platform),
                'url' => $url,
                'image_url' => null,
                'published_at' => trim((string) ($entry['published_at'] ?? '')) ?: null,
                'platform' => $platform,
            ];
        }

        return $this->enrichSocialImages($items);
    }

    private function cleanMarkdownSnippet(string $markdown): string
    {
        if (trim($markdown) === '') {
            return '';
        }

        $cleaned = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $markdown) ?? $markdown;
        $cleaned = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/^#{1,6}\s*/m', '', $cleaned) ?? $cleaned;
        $cleaned = str_replace(['**', '__', '`'], '', $cleaned);
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', $cleaned));

        return mb_substr($cleaned, 0, 280);
    }

    private function firstMarkdownImage(string $markdown): ?string
    {
        if (preg_match('/!\[[^\]]*\]\((https?:\/\/[^)\s]+)\)/i', $markdown, $match) !== 1) {
            return null;
        }

        return $this->cleanUrl($match[1]);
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
