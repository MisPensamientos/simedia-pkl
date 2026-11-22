<?php

namespace App\Services\News;

/**
 * Turns raw feed candidates into rows the `news_items` table accepts.
 *
 * This is a direct port of `narvia-v1-fe/src/lib/narvia-news-source.ts`. The rules are the product
 * decisions that file already made, so they are copied rather than reinvented: two items per
 * publisher keeps one outlet from filling the strip, listing and tag pages are never articles, and a
 * URL is canonicalised so the same story refreshed twice updates one row instead of adding a second.
 */
final class NewsSourceNormalizer
{
    /** Listing pages aggregate several articles and must never become a card. */
    private const LISTING_SEGMENTS = [
        'tag', 'tags', 'topik', 'topic', 'kanal', 'category', 'kategori',
        'indeks', 'index', 'search', 'latest', 'terbaru',
    ];

    private const TRACKING_PARAMS = ['fbclid', 'gclid', 'igshid', 'mc_cid', 'mc_eid', 'ref', 'source'];

    /** Hosts whose images the browser can display without downloading them first. */
    public const IMAGE_HOSTS = [
        'kompas.com', 'detik.net.id', 'detik.com', 'kumparan.com', 'narasi.tv',
        'antaranews.com', 'cnnindonesia.com', 'cnbcindonesia.com',
        'tribunnews.com', 'tstatic.net',
    ];

    /**
     * Publisher domains and their label.
     *
     * Longest domain first: `cnbcindonesia.com` ends with `indonesia.com`, and a shorter entry
     * matching first would label the wrong publisher.
     */
    private const SOURCES = [
        'cnbcindonesia.com' => 'CNBC Indonesia',
        'cnnindonesia.com' => 'CNN Indonesia',
        'antaranews.com' => 'Antara',
        'kompas.com' => 'Kompas',
        'detik.com' => 'Detik',
        'kumparan.com' => 'Kumparan',
        'narasi.tv' => 'Narasi TV',
        'tribunnews.com' => 'Tribunnews',
    ];

    private const KUMPARAN_IMAGE_TRANSFORM = 'fl_progressive,fl_lossy,c_fill,f_auto,q_auto:best,w_512';

    /**
     * The publisher a URL belongs to, or null when the host is not one we accept.
     */
    public function sourceForUrl(string $value): ?string
    {
        $host = $this->hostFor($value);

        if ($host === null) {
            return null;
        }

        foreach (self::SOURCES as $domain => $label) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Whether a URL points at one article rather than a section, tag, or index page.
     */
    public function isArticleUrl(string $value): bool
    {
        $source = $this->sourceForUrl($value);
        $host = $this->hostFor($value);

        if ($source === null || $host === null) {
            return false;
        }

        $segments = $this->pathSegments($value);

        if ($host === 'indeks.kompas.com' || $segments === []) {
            return false;
        }

        foreach ($segments as $segment) {
            if (in_array($segment, self::LISTING_SEGMENTS, true)) {
                return false;
            }
        }

        if ($source === 'Kompas') {
            $readIndex = array_search('read', $segments, true);

            return $readIndex !== false && count($segments) > $readIndex + 1;
        }

        if ($source === 'Tribunnews') {
            // National Tribun paths use `/YYYY/MM/DD/slug`; the regional desks use
            // `/section/<numeric id>/slug`. Both are articles; tag/index pages are not.
            foreach ($segments as $index => $segment) {
                if (preg_match('/^\d{4}$/', $segment) === 1) {
                    return preg_match('/^\d{2}$/', $segments[$index + 1] ?? '') === 1
                        && preg_match('/^\d{2}$/', $segments[$index + 2] ?? '') === 1
                        && isset($segments[$index + 3])
                        && $segments[$index + 3] !== '';
                }
            }

            return count($segments) >= 3
                && ctype_digit($segments[1] ?? '')
                && strlen($segments[1]) >= 4;
        }

        if ($source === 'Detik') {
            foreach ($segments as $segment) {
                if (preg_match('/^d-\d+$/', $segment) === 1) {
                    return true;
                }
            }

            return false;
        }

        // Antara: `/berita/<numeric id>/<slug>`.
        if ($source === 'Antara') {
            return ($segments[0] ?? null) === 'berita' && ctype_digit($segments[1] ?? '');
        }

        // CNN and CNBC share a shape: `<section>/<stamp>-<channel>-<id>/<slug>`, where the stamp is
        // a 14-digit `YmdHis`. Section pages stop at the first segment.
        if ($source === 'CNN Indonesia' || $source === 'CNBC Indonesia') {
            return count($segments) >= 3 && preg_match('/^\d{14}-\d+-\d+$/', $segments[1]) === 1;
        }

        // Kumparan and Narasi TV article slugs are not uniform, but their listing pages are.
        return count($segments) >= 2;
    }

    /**
     * Force https, drop the fragment, and remove tracking parameters.
     */
    public function canonicalizeUrl(string $value): ?string
    {
        $parts = parse_url(trim($value));

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        $query = [];

        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);

            foreach (array_keys($query) as $key) {
                $key = (string) $key;

                if (str_starts_with($key, 'utm_') || in_array(strtolower($key), self::TRACKING_PARAMS, true)) {
                    unset($query[$key]);
                }
            }
        }

        $url = 'https://'.$parts['host'].($parts['path'] ?? '');

        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            $url = 'https://'.$parts['host'].':'.$parts['port'].($parts['path'] ?? '').($query !== [] ? '?'.http_build_query($query) : '');
        }

        return $url;
    }

    /**
     * A published timestamp, or null when the value carries no date.
     *
     * Relative wording is understood because the feeds use it ("3 hours ago", "baru saja").
     */
    public function parsePublishedAt(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);

        if ($text === '') {
            return null;
        }

        if (preg_match('/^(just now|baru saja)$/i', $text) === 1) {
            return now()->toIso8601String();
        }

        if (preg_match('/^(\d+)\s+(minute|hour|day|week|month|year)s?\s+ago$/i', $text, $match) === 1) {
            $amount = (int) $match[1];

            return match (strtolower($match[2])) {
                'minute' => now()->subMinutes($amount)->toIso8601String(),
                'hour' => now()->subHours($amount)->toIso8601String(),
                'day' => now()->subDays($amount)->toIso8601String(),
                'week' => now()->subWeeks($amount)->toIso8601String(),
                'month' => now()->subMonths($amount)->toIso8601String(),
                default => now()->subYears($amount)->toIso8601String(),
            };
        }

        $timestamp = strtotime($text);

        return $timestamp === false ? null : date('c', $timestamp);
    }

    /**
     * An image URL the browser can load, or null when the host is not a publisher CDN.
     */
    public function normalizeImageUrl(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $parts = parse_url(trim($value));

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || strtolower($parts['scheme']) !== 'https') {
            return null;
        }

        $host = strtolower(preg_replace('/^www\./', '', $parts['host']) ?? $parts['host']);
        $trusted = false;

        foreach (self::IMAGE_HOSTS as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                $trusted = true;

                break;
            }
        }

        if (! $trusted) {
            return null;
        }

        $path = $parts['path'] ?? '';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        // Kumparan's raw Cloudinary URL answers 401 until the site's own transform is inserted.
        if ($host === 'blue.kumparan.com' && str_contains($path, '/image/upload/')) {
            [$prefix, $rest] = explode('/image/upload/', $path, 2);
            $first = explode('/', $rest, 2)[0] ?? '';

            if ($rest !== '' && $first !== '' && ! str_contains($first, ',')) {
                $path = $prefix.'/image/upload/'.self::KUMPARAN_IMAGE_TRANSFORM.'/'.$rest;
            }
        }

        return 'https://'.$parts['host'].$path.$query;
    }

    /**
     * Normalise feed candidates and pick a balanced list across sources.
     *
     * Every candidate is validated once, then kept in its publisher's bucket. The final list takes
     * one item from each bucket per round, so a single outlet can never fill the strip. The fourth
     * argument is kept for callers that still pass the old cap; it no longer truncates a source.
     *
     * @param  array<int, mixed>  $candidates
     * @param  array{key: string, scope: string, location_id: string|null, category: string, keywords?: list<string>, fallback_keyword?: string}  $feed
     * @return array{items: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>, duplicate_count: int, source_counts: array<string, int>}
     */
    public function normalize(array $candidates, array $feed, int $limit = 20, int $maxPerSource = 2): array
    {
        $buckets = [];
        $rejected = [];
        $seen = [];
        $duplicates = 0;
        $needles = $this->locationNeedles($feed);

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                $rejected[] = ['reason' => 'missing-title'];

                continue;
            }

            $title = $this->cleanText($candidate['title'] ?? null, 200);

            if ($title === '') {
                $rejected[] = ['reason' => 'missing-title'];

                continue;
            }

            $url = is_string($candidate['url'] ?? null) ? $this->canonicalizeUrl($candidate['url']) : null;

            if ($url === null) {
                $rejected[] = ['title' => $title, 'reason' => 'invalid-url'];

                continue;
            }

            $source = $this->sourceForUrl($url);

            if ($source === null) {
                $rejected[] = ['title' => $title, 'url' => $url, 'reason' => 'unsupported-source'];

                continue;
            }

            if (! $this->isArticleUrl($url)) {
                $rejected[] = ['title' => $title, 'url' => $url, 'reason' => 'listing-page'];

                continue;
            }

            if ($feed['scope'] === 'local') {
                $haystack = strtolower($title);
                $matches = false;

                foreach ($needles as $needle) {
                    if (str_contains($haystack, $needle)) {
                        $matches = true;

                        break;
                    }
                }

                if (! $matches) {
                    $rejected[] = ['title' => $title, 'url' => $url, 'reason' => 'outside-location'];

                    continue;
                }
            }

            $publishedAt = $this->parsePublishedAt($candidate['date'] ?? null);

            if ($publishedAt === null) {
                $rejected[] = ['title' => $title, 'url' => $url, 'reason' => 'missing-date'];

                continue;
            }

            if (isset($seen[$url])) {
                $duplicates++;

                continue;
            }

            $titleKey = mb_strtolower($title);

            if (isset($seen['title:'.$titleKey])) {
                $duplicates++;

                continue;
            }

            $seen[$url] = true;
            $seen['title:'.$titleKey] = true;

            $buckets[$source][] = [
                'external_id' => 'news-'.$feed['key'].'-'.$this->stableHash($url),
                'scope' => $feed['scope'],
                'location_id' => $feed['location_id'] ?? null,
                'source' => $source,
                'title' => $title,
                'summary' => $this->cleanText($candidate['snippet'] ?? null, 280),
                'image_url' => $this->normalizeImageUrl($candidate['imageUrl'] ?? null),
                'url' => $url,
                'published_at' => $publishedAt,
                'category' => $feed['category'],
                'is_breaking' => false,
            ];
        }

        foreach ($buckets as &$bucket) {
            usort($bucket, fn (array $a, array $b): int => strtotime($b['published_at']) <=> strtotime($a['published_at']));
        }
        unset($bucket);

        $items = [];
        $sourceCounts = [];
        $limit = max(1, $limit);

        while (count($items) < $limit) {
            $taken = false;

            foreach (array_keys($buckets) as $source) {
                if ($buckets[$source] === []) {
                    continue;
                }

                $items[] = array_shift($buckets[$source]);
                $sourceCounts[$source] = ($sourceCounts[$source] ?? 0) + 1;
                $taken = true;

                if (count($items) >= $limit) {
                    break;
                }
            }

            if (! $taken) {
                break;
            }
        }

        return [
            'items' => $items,
            'rejected' => $rejected,
            'duplicate_count' => $duplicates,
            'source_counts' => $sourceCounts,
        ];
    }

    /**
     * Pick a balanced list from already-normalised items.
     *
     * Used by the local merge, where old rows and fresh rows are one pool: newest first inside each
     * source, then one per source per round.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{items: array<int, array<string, mixed>>, source_counts: array<string, int>}
     */
    public function pickBalanced(array $items, int $limit = 20): array
    {
        $buckets = [];

        foreach ($items as $item) {
            $source = (string) ($item['source'] ?? '');

            if ($source !== '') {
                $buckets[$source][] = $item;
            }
        }

        foreach ($buckets as &$bucket) {
            usort($bucket, fn (array $a, array $b): int => strtotime((string) $b['published_at']) <=> strtotime((string) $a['published_at']));
        }
        unset($bucket);

        $picked = [];
        $counts = [];
        $limit = max(1, $limit);

        while (count($picked) < $limit) {
            $taken = false;

            foreach (array_keys($buckets) as $source) {
                if ($buckets[$source] === []) {
                    continue;
                }

                $picked[] = array_shift($buckets[$source]);
                $counts[$source] = ($counts[$source] ?? 0) + 1;
                $taken = true;

                if (count($picked) >= $limit) {
                    break;
                }
            }

            if (! $taken) {
                break;
            }
        }

        return ['items' => $picked, 'source_counts' => $counts];
    }

    /**
     * The lower-case words that place an article in a feed's edition.
     *
     * A national feed matches nothing, so it takes every article. A local one matches its province
     * keywords, plus the one fallback word for a province the publishers only cover under another
     * name. Empty strings are dropped: `str_contains($haystack, '')` is always true, which would
     * quietly turn the filter off.
     *
     * @param  array{scope: string, keywords?: list<string>, fallback_keyword?: string}  $feed
     * @return list<string>
     */
    private function locationNeedles(array $feed): array
    {
        if ($feed['scope'] !== 'local') {
            return [];
        }

        $words = $feed['keywords'] ?? [];
        $words[] = $feed['fallback_keyword'] ?? '';
        $needles = [];

        foreach ($words as $word) {
            $needle = strtolower(trim((string) $word));

            if ($needle !== '') {
                $needles[] = $needle;
            }
        }

        return $needles;
    }

    /**
     * Strip markup, decode entities, collapse whitespace, and cap the length.
     */
    public function cleanText(mixed $value, int $maxLength): string
    {
        if (! is_string($value)) {
            return '';
        }

        $text = preg_replace('/<[^>]*>/', ' ', $value) ?? $value;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/', ' ', $text));

        return mb_substr($text, 0, $maxLength);
    }

    private function hostFor(string $value): ?string
    {
        $host = parse_url(trim($value), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower((string) preg_replace('/^www\./', '', $host)) : null;
    }

    /**
     * @return array<int, string>
     */
    private function pathSegments(string $value): array
    {
        $path = parse_url(trim($value), PHP_URL_PATH);

        if (! is_string($path)) {
            return [];
        }

        return array_values(array_map(
            fn (string $segment): string => strtolower(rawurldecode($segment)),
            array_filter(explode('/', $path), fn (string $segment): bool => $segment !== '')
        ));
    }

    /** FNV-1a 32-bit, base36: short, stable, and identical to the JS implementation. */
    private function stableHash(string $value): string
    {
        $hash = 2166136261;
        $length = strlen($value);

        for ($index = 0; $index < $length; $index++) {
            $hash ^= ord($value[$index]);
            $hash = ($hash * 16777619) & 0xFFFFFFFF;
        }

        return base_convert((string) $hash, 10, 36);
    }
}
