<?php

namespace App\Services\News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Searches the publishers we already read, by keyword, when `news_items` has no match.
 *
 * The feed cache is a snapshot; it is not an index. This service reads the publishers' own search
 * pages and feeds, keeps only articles whose title or summary contains the keyword, and returns a
 * short, recent list for the Sentiment reference picker. Nothing is fetched from a URL supplied by
 * a request: every root is fixed here.
 */
class NewsKeywordSearcher
{
    private const LIMIT = 8;

    private const DAYS = 30;

    private const LINKS_PER_SOURCE = 4;

    public function __construct(private readonly NewsFetcher $fetcher) {}

    /**
     * @return array{items: list<array<string, mixed>>, warnings: list<string>}
     */
    public function search(string $keyword): array
    {
        $keyword = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $keyword)));
        $cacheKey = 'news-search:'.sha1($keyword);

        /** @var array{items: list<array<string, mixed>>, warnings: list<string>} $result */
        $result = Cache::remember($cacheKey, now()->addMinutes(30), fn (): array => $this->scrape($keyword));

        return $result;
    }

    /**
     * @return array{items: list<array<string, mixed>>, warnings: list<string>}
     */
    private function scrape(string $keyword): array
    {
        $query = rawurlencode($keyword);

        $roots = [
            'antara' => 'https://www.antaranews.com/search?q='.$query,
            'kompas' => 'https://search.kompas.com/search?q='.$query.'&sort=latest',
            'detik' => 'https://www.detik.com/search/searchall?query='.$query,
            'cnn' => 'https://www.cnnindonesia.com/rss',
            'cnbc' => 'https://www.cnbcindonesia.com/rss',
            'kumparan' => 'https://lapi.kumparan.com/v2.0/rss/',
            'narasi' => 'https://narasi.tv/sitemap/news.xml',
        ];

        $bodies = $this->fetcher->fetchMany(array_values($roots), 7);
        $warnings = [];
        $candidates = [];

        foreach (['antara', 'kompas', 'detik'] as $source) {
            $body = $bodies[$roots[$source]] ?? null;

            if ($body === null) {
                $warnings[] = "{$source}: no search page answered.";

                continue;
            }

            $pattern = match ($source) {
                'antara' => '/https:\/\/[^"\'\s<>]*antaranews\.com\/berita\/\d+\/[^"\'\s<>]+/i',
                'kompas' => '/https:\/\/[^"\'\s<>]*kompas\.com\/read\/[^"\'\s<>]+/i',
                default => '/https:\/\/[^"\'\s<>]*detik\.com\/[^"\'\s<>]*d-\d+[^"\'\s<>]*/i',
            };

            preg_match_all($pattern, $body, $matches);
            $links = array_slice(array_values(array_unique($matches[0] ?? [])), 0, self::LINKS_PER_SOURCE);

            if ($links === []) {
                continue;
            }

            foreach ($this->readArticles($links) as $article) {
                $candidates[] = $article;
            }
        }

        foreach (['cnn' => 'CNN Indonesia', 'cnbc' => 'CNBC Indonesia', 'kumparan' => 'Kumparan'] as $source => $label) {
            $body = $bodies[$roots[$source]] ?? null;

            if ($body === null) {
                $warnings[] = "{$label}: no feed answered.";

                continue;
            }

            try {
                foreach ($this->fetcher->candidates($body) as $candidate) {
                    $candidate['source'] = $label;
                    $candidates[] = $candidate;
                }
            } catch (Throwable) {
                $warnings[] = "{$label}: the feed could not be read.";
            }
        }

        $narasi = $bodies[$roots['narasi']] ?? null;

        if ($narasi !== null) {
            foreach ($this->fetcher->sitemapCandidates($narasi) as $candidate) {
                $candidate['source'] = 'Narasi';
                $candidates[] = $candidate;
            }
        } else {
            $warnings[] = 'Narasi: no sitemap answered.';
        }

        $cutoff = now()->subDays(self::DAYS);
        $seen = [];
        $items = [];

        foreach ($candidates as $candidate) {
            $url = is_string($candidate['url'] ?? null) ? trim($candidate['url']) : '';
            $title = is_string($candidate['title'] ?? null) ? trim(strip_tags($candidate['title'])) : '';
            $summary = is_string($candidate['snippet'] ?? null) ? trim(strip_tags($candidate['snippet'])) : '';

            if ($url === '' || $title === '' || isset($seen[$url])) {
                continue;
            }

            $haystack = mb_strtolower($title.' '.$summary);

            if (! str_contains($haystack, $keyword)) {
                continue;
            }

            $timestamp = $this->timestamp($candidate['date'] ?? null);

            if ($timestamp === null || $timestamp->lessThan($cutoff)) {
                continue;
            }

            $seen[$url] = true;
            $items[] = [
                'title' => $title,
                'source' => $this->source($url, $candidate['source'] ?? null),
                'url' => $url,
                'publishedAt' => $timestamp->toIso8601String(),
                'summary' => mb_substr($summary, 0, 400),
                'imageUrl' => is_string($candidate['imageUrl'] ?? null) ? $candidate['imageUrl'] : null,
            ];
        }

        usort($items, static fn (array $left, array $right): int => strcmp($right['publishedAt'], $left['publishedAt']));
        $items = array_slice($items, 0, self::LIMIT);

        if ($items === []) {
            $warnings[] = "{$keyword}: no article in the last ".self::DAYS.' days mentions it.';
        }

        return ['items' => $items, 'warnings' => $warnings];
    }

    /**
     * @param  list<string>  $links
     * @return list<array<string, mixed>>
     */
    private function readArticles(array $links): array
    {
        $bodies = $this->fetcher->fetchMany($links, 4);
        $articles = [];

        foreach ($links as $url) {
            $body = $bodies[$url] ?? null;

            if ($body === null) {
                continue;
            }

            $meta = $this->fetcher->articleMeta($body);

            if ($meta['title'] === '') {
                continue;
            }

            $articles[] = [
                'title' => $meta['title'],
                'url' => $url,
                'date' => $meta['publishedAt'],
                'snippet' => $meta['description'],
                'imageUrl' => $meta['imageUrl'],
                'source' => $this->source($url),
            ];
        }

        return $articles;
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function source(string $url, ?string $fallback = null): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            str_contains($host, 'antaranews.com') => 'Antara',
            str_contains($host, 'kompas.com') => 'Kompas',
            str_contains($host, 'detik.com') => 'Detik',
            str_contains($host, 'cnnindonesia.com') => 'CNN Indonesia',
            str_contains($host, 'cnbcindonesia.com') => 'CNBC Indonesia',
            str_contains($host, 'kumparan.com') => 'Kumparan',
            str_contains($host, 'narasi.tv') => 'Narasi',
            default => $fallback ?? 'News source',
        };
    }
}
