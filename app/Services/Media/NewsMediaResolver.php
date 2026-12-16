<?php

namespace App\Services\Media;

use App\Services\News\NewsFetcher;
use App\Services\Search\KeenableClient;
use App\Support\HttpUserAgent;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Extracts clean, high-resolution news photographs using a 4-layer pipeline:
 *
 * 1. WordPress REST API (`wp:featuredmedia`) for regional WordPress portals — recovers the raw
 *    original upload without watermarked OG-card frames (`og-cache`).
 * 2. Direct HTML parsing (`og:image`, JSON-LD `NewsArticle.image`, and `<article>`/`<figure>`
 *    `<img>` including lazy-load `data-src` / `srcset`) for multi-photo carousel support.
 * 3. Indonesian news CDN URL upscaling (Detik/CNN/CNBC, Antara, Kompas/Tribun) to request HD assets.
 * 4. Keenable `POST /v1/fetch` live batch fallback (`max_age_hours: 0`, `images: 10`) whenever
 *    direct HTTP is blocked (403/Cloudflare) or yields no usable photograph.
 */
final class NewsMediaResolver
{
    private const MAX_IMAGES_PER_ARTICLE = 5;

    /** @var list<string> */
    private const BLOCKED_IMAGE_PATTERNS = [
        'gravatar.com',
        '/avatar/',
        '/avatars/',
        'favicon',
        'apple-touch-icon',
        '/logo',
        '-logo.',
        '_logo.',
        'default-og',
        'placeholder',
        'spacer.gif',
        'pixel.gif',
        '1x1.',
        'doubleclick.net',
        'googlesyndication',
        'facebook.com/tr',
    ];

    public function __construct(
        private readonly ?NewsFetcher $fetcher = null,
        private readonly ?KeenableClient $keenable = null,
    ) {}

    /**
     * Resolve high-res cover + gallery images for a single news article.
     *
     * @return list<string>
     */
    public function resolveForArticle(string $url, ?string $html = null, bool $allowKeenableFallback = true): array
    {
        $batch = $this->resolveBatch(
            [$url],
            $html !== null ? [$url => $html] : [],
            allowKeenableFallback: $allowKeenableFallback,
        );

        return $batch[$url] ?? [];
    }

    /**
     * Resolve clean, high-resolution photo URLs for multiple article URLs concurrently.
     *
     * @param  list<string>  $urls
     * @param  array<string, ?string>  $prefetchedBodies
     * @return array<string, list<string>>
     */
    public function resolveBatch(
        array $urls,
        array $prefetchedBodies = [],
        bool $allowKeenableFallback = true,
    ): array {
        $urls = array_values(array_unique(array_filter(
            $urls,
            static fn (mixed $url): bool => is_string($url) && trim($url) !== '',
        )));

        if ($urls === []) {
            return [];
        }

        $fetcher = $this->fetcher ?? app(NewsFetcher::class);
        $toFetch = array_values(array_filter(
            $urls,
            static fn (string $url): bool => ! array_key_exists($url, $prefetchedBodies),
        ));
        $bodies = $prefetchedBodies;

        if ($toFetch !== []) {
            $bodies = array_merge($bodies, $fetcher->fetchMany($toFetch, 6));
        }

        $resolved = [];
        $needsKeenable = [];

        foreach ($urls as $url) {
            $html = $bodies[$url] ?? null;
            $images = [];

            if (is_string($html) && $html !== '') {
                $images = $this->extractImagesFromHtml($html, $url);

                // Regional WordPress sites often stamp a branded overlay onto `og-cache` images;
                // query wp-json for the clean raw featured image when WordPress is detected.
                if ($this->looksLikeWordPress($html) && ($images === [] || $this->isWatermarkedOgCache($images[0]))) {
                    $wpFeatured = $this->fetchWordPressFeaturedImage($url);

                    if ($wpFeatured !== null) {
                        $images = $this->prependUnique($wpFeatured, $images);
                    }
                }
            }

            if ($images === []) {
                $needsKeenable[] = $url;
            }

            $resolved[$url] = array_slice($images, 0, self::MAX_IMAGES_PER_ARTICLE);
        }

        $keenable = $this->keenable ?? app(KeenableClient::class);

        if ($allowKeenableFallback && $needsKeenable !== [] && $keenable->isConfigured()) {
            try {
                $fetched = $keenable->fetchBatch($needsKeenable, maxChars: 600, images: 10, maxAgeHours: 0.0);

                foreach ($needsKeenable as $url) {
                    $entry = $fetched[$url] ?? null;

                    if (! is_array($entry)) {
                        continue;
                    }

                    $keenableImages = $this->extractImagesFromKeenableEntry($entry, $url);

                    if ($keenableImages !== []) {
                        $resolved[$url] = array_slice($keenableImages, 0, self::MAX_IMAGES_PER_ARTICLE);
                    }
                }
            } catch (Throwable) {
                // Keep whatever direct extraction already found; never crash search on media fallback.
            }
        }

        return $resolved;
    }

    /**
     * Extract ordered, upscaled, de-duplicated image URLs from an HTML document.
     *
     * @return list<string>
     */
    public function extractImagesFromHtml(string $html, string $baseUrl): array
    {
        $fetcher = $this->fetcher ?? app(NewsFetcher::class);
        $meta = $fetcher->articleMeta($html);
        $ordered = [];
        $seen = [];

        $push = function (?string $raw, bool $front = false) use ($baseUrl, &$ordered, &$seen): void {
            $clean = $this->normalizeCandidateUrl($raw, $baseUrl);

            if ($clean === null || isset($seen[$clean])) {
                return;
            }

            $seen[$clean] = true;

            if ($front) {
                array_unshift($ordered, $clean);
            } else {
                $ordered[] = $clean;
            }
        };

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);

        // 1. Primary meta / JSON-LD hero image.
        $metaHero = is_string($meta['imageUrl'] ?? null) ? $meta['imageUrl'] : null;

        if ($metaHero !== null && ! $this->isWatermarkedOgCache($metaHero)) {
            $push($metaHero);
        }

        // 2. Article / figure editorial images (including lazy-loaded data-src & srcset).
        $imgQueries = [
            '//article//figure//img',
            '//article//img',
            '//main//figure//img',
            '//figure//img',
        ];

        foreach ($imgQueries as $query) {
            foreach ($xpath->query($query) ?: [] as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }

                if ($this->isTooSmallAttr($node)) {
                    continue;
                }

                foreach ($this->extractImgAttributeUrls($node) as $candidate) {
                    $push($candidate);
                }

                if (count($ordered) >= self::MAX_IMAGES_PER_ARTICLE) {
                    break 2;
                }
            }
        }

        // 3. Fall back to OG-cache hero only if no cleaner editorial photo was found.
        if ($metaHero !== null) {
            $push($metaHero);
        }

        return array_slice($ordered, 0, self::MAX_IMAGES_PER_ARTICLE);
    }

    /**
     * Extract ordered, upscaled image URLs from a single Keenable `POST /v1/fetch` result entry.
     *
     * @param  array<string, mixed>  $entry
     * @return list<string>
     */
    public function extractImagesFromKeenableEntry(array $entry, string $baseUrl): array
    {
        $ordered = [];
        $seen = [];

        $push = function (?string $raw) use ($baseUrl, &$ordered, &$seen): void {
            $clean = $this->normalizeCandidateUrl($raw, $baseUrl);

            if ($clean === null || isset($seen[$clean])) {
                return;
            }

            $seen[$clean] = true;
            $ordered[] = $clean;
        };

        $mainImage = is_string($entry['image'] ?? null) ? $entry['image'] : null;

        if ($mainImage !== null && ! $this->isWatermarkedOgCache($mainImage)) {
            $push($mainImage);
        }

        if (is_array($entry['images'] ?? null)) {
            foreach ($entry['images'] as $item) {
                if (is_array($item) && is_string($item['url'] ?? null)) {
                    $push($item['url']);
                } elseif (is_string($item)) {
                    $push($item);
                }

                if (count($ordered) >= self::MAX_IMAGES_PER_ARTICLE) {
                    break;
                }
            }
        }

        if ($mainImage !== null) {
            $push($mainImage);
        }

        return array_slice($ordered, 0, self::MAX_IMAGES_PER_ARTICLE);
    }

    /**
     * Upgrade common Indonesian news CDN thumbnail URLs to high-resolution variants.
     */
    public function upscaleUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return $url;
        }

        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';
        $query = $parts['query'] ?? '';

        // Detik / CNN Indonesia / CNBC Indonesia CDN: ?w=650&q=90 -> ?w=1200&q=90
        if ($host === 'akcdn.detik.net.id' || str_ends_with($host, '.detik.net.id')) {
            parse_str($query, $params);
            $width = isset($params['w']) && is_numeric($params['w']) ? (int) $params['w'] : null;

            if ($width !== null && $width < 1000) {
                $params['w'] = '1200';
                $params['q'] = $params['q'] ?? '90';

                return $this->rebuildUrl($parts, $path, http_build_query($params));
            }
        }

        // Antara News CDN: /cache/800x533/ or /cache/730x487/ -> /cache/1200x800/
        if ($host === 'img.antaranews.com' || $host === 'cdn.antaranews.com') {
            $upgradedPath = preg_replace('#/cache/\d{3}x\d{3}/#', '/cache/1200x800/', $path);

            if (is_string($upgradedPath) && $upgradedPath !== $path) {
                return $this->rebuildUrl($parts, $upgradedPath, $query);
            }
        }

        // Kompas CDN: /crops/.../750x500/ -> /crops/.../1200x800/
        if ($host === 'asset.kompas.com' && preg_match('#(/crops/.+?/)(\d{2,4})x(\d{2,4})/#', $path, $match) === 1) {
            if ((int) $match[2] < 1000) {
                $upgradedPath = preg_replace('#(/crops/.+?/)(\d{2,4})x(\d{2,4})/#', '${1}1200x800/', $path, 1);

                if (is_string($upgradedPath) && $upgradedPath !== $path) {
                    return $this->rebuildUrl($parts, $upgradedPath, $query);
                }
            }
        }

        // WordPress resized suffix: filename-300x200.jpg -> filename.jpg
        if (str_contains($path, '/wp-content/uploads/') && preg_match('/-\d{2,3}x\d{2,3}(\.(?:jpe?g|png|webp))$/i', $path) === 1) {
            $upgradedPath = preg_replace('/-\d{2,3}x\d{2,3}(\.(?:jpe?g|png|webp))$/i', '$1', $path);

            if (is_string($upgradedPath) && $upgradedPath !== $path) {
                return $this->rebuildUrl($parts, $upgradedPath, $query);
            }
        }

        return $url;
    }

    /**
     * Query the WordPress REST API for the clean raw `wp:featuredmedia` URL of a post.
     */
    private function fetchWordPressFeaturedImage(string $articleUrl): ?string
    {
        $parts = parse_url($articleUrl);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'], $parts['path'])) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', trim($parts['path'], '/'))));
        $slug = end($segments);

        if (! is_string($slug) || $slug === '' || str_contains($slug, '.')) {
            return null;
        }

        $endpoint = sprintf(
            '%s://%s/wp-json/wp/v2/posts?slug=%s&_embed=wp:featuredmedia',
            strtolower($parts['scheme']),
            $parts['host'],
            rawurlencode($slug),
        );

        try {
            $response = Http::withHeaders([
                'User-Agent' => HttpUserAgent::BROWSER,
                'Accept' => 'application/json',
            ])
                ->timeout(4)
                ->connectTimeout(2)
                ->get($endpoint);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $decoded = $response->json();

        if (! is_array($decoded) || ! isset($decoded[0]) || ! is_array($decoded[0])) {
            return null;
        }

        $media = $decoded[0]['_embedded']['wp:featuredmedia'][0] ?? null;

        if (! is_array($media)) {
            return null;
        }

        $sourceUrl = is_string($media['source_url'] ?? null) ? $media['source_url'] : null;

        return $this->normalizeCandidateUrl($sourceUrl, $articleUrl);
    }

    private function looksLikeWordPress(string $html): bool
    {
        return str_contains($html, '/wp-content/') || str_contains($html, 'wp-json');
    }

    private function isWatermarkedOgCache(string $url): bool
    {
        $lower = strtolower($url);

        return str_contains($lower, 'og-cache') || str_contains($lower, 'og_cache');
    }

    private function normalizeCandidateUrl(?string $raw, string $baseUrl): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($trimmed === '' || str_starts_with(strtolower($trimmed), 'data:')) {
            return null;
        }

        try {
            $resolved = (string) UriResolver::resolve(new Uri($baseUrl), new Uri($trimmed));
        } catch (Throwable) {
            return null;
        }

        $parts = parse_url($resolved);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        if ($scheme === 'http') {
            $resolved = 'https://'.substr($resolved, 7);
        }

        $pathLower = strtolower((string) ($parts['path'] ?? ''));

        if (str_ends_with($pathLower, '.svg') || str_ends_with($pathLower, '.ico')) {
            return null;
        }

        $fullLower = strtolower($resolved);

        foreach (self::BLOCKED_IMAGE_PATTERNS as $pattern) {
            if (str_contains($fullLower, $pattern)) {
                return null;
            }
        }

        return $this->upscaleUrl($resolved);
    }

    /**
     * @return list<string>
     */
    private function extractImgAttributeUrls(DOMElement $img): array
    {
        $urls = [];

        foreach (['data-srcset', 'srcset'] as $attr) {
            $largest = $this->largestSrcset($img->getAttribute($attr));

            if ($largest !== null) {
                $urls[] = $largest;
            }
        }

        foreach (['data-src', 'data-lazy-src', 'data-original', 'data-full-url', 'src'] as $attr) {
            $value = trim($img->getAttribute($attr));

            if ($value !== '') {
                $urls[] = $value;
            }
        }

        return $urls;
    }

    private function isTooSmallAttr(DOMElement $img): bool
    {
        $width = ctype_digit($img->getAttribute('width')) ? (int) $img->getAttribute('width') : null;
        $height = ctype_digit($img->getAttribute('height')) ? (int) $img->getAttribute('height') : null;

        return ($width !== null && $width < 200) || ($height !== null && $height < 150);
    }

    private function largestSrcset(string $srcset): ?string
    {
        if (trim($srcset) === '') {
            return null;
        }

        $best = null;
        $bestWeight = -1;

        foreach (explode(',', $srcset) as $entry) {
            $parts = preg_split('/\s+/', trim($entry));

            if (! is_array($parts) || $parts[0] === '') {
                continue;
            }

            $weight = 0;

            if (isset($parts[1]) && preg_match('/^(\d+(?:\.\d+)?)(w|x)$/i', $parts[1], $match) === 1) {
                $weight = strtolower($match[2]) === 'w' ? (int) $match[1] : (int) ((float) $match[1] * 1000);
            }

            if ($weight >= $bestWeight) {
                $bestWeight = $weight;
                $best = $parts[0];
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $existing
     * @return list<string>
     */
    private function prependUnique(string $first, array $existing): array
    {
        $filtered = array_values(array_filter(
            $existing,
            static fn (string $item): bool => $item !== $first,
        ));

        return [$first, ...$filtered];
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function rebuildUrl(array $parts, string $path, string $query): string
    {
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$host.$port.$path.($query !== '' ? '?'.$query : '');
    }
}
