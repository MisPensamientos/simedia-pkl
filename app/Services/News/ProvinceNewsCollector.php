<?php

namespace App\Services\News;

use App\Support\Provinces;

/**
 * Collects local candidates for one province from every publisher that can answer.
 *
 * All source roots are fetched in one pool and cached for the lifetime of the refresh; repeated
 * provinces reuse the national feeds. Article pages are read in a small pool and capped per source.
 */
final class ProvinceNewsCollector
{
    private const MAX_ARTICLE_PAGES = 4;

    /** @var array<string, ?string> */
    private array $cache = [];

    public function __construct(
        private readonly NewsFetcher $fetcher,
        private readonly NarasiSitemapParser $narasi,
    ) {}

    /**
     * @param  list<string>  $keywords
     * @return array<int, array<string, mixed>>
     */
    public function candidates(string $province, array $keywords): array
    {
        $query = $keywords[0] ?? $province;
        $feed = Provinces::feedFor($province);

        if ($feed === null && $province === 'DKI Jakarta') {
            $feed = 'https://www.antaranews.com/rss/metro.xml';
        }

        $kompas = 'https://search.kompas.com/search?q='.rawurlencode($query).'&sort=latest';
        $detik = 'https://www.detik.com/search/searchall?query='.rawurlencode($query);

        $roots = array_values(array_filter([
            $feed,
            $kompas,
            $detik,
            'https://lapi.kumparan.com/v2.0/rss/',
            'https://narasi.tv/sitemap/news.xml',
            'https://www.cnnindonesia.com/rss',
            'https://www.cnbcindonesia.com/rss',
        ]));

        $this->warm($roots);

        $candidates = [];

        if ($feed !== null) {
            $this->merge($candidates, $this->rss($feed));
        }

        $this->merge($candidates, $this->searchPage($this->cache[$kompas] ?? null, '/https:\/\/[^"\'\\s]+\/read\/[^"\'\\s]+/'));
        $this->merge($candidates, $this->searchPage($this->cache[$detik] ?? null, '/https:\/\/[^"\'\\s]*detik\.com\/[^"\'\\s]*d-\d+[^"\'\\s]*/'));

        $this->merge($candidates, $this->rss('https://lapi.kumparan.com/v2.0/rss/'));

        $sitemap = $this->cache['https://narasi.tv/sitemap/news.xml'] ?? null;

        if ($sitemap !== null) {
            foreach ($this->narasi->parse($sitemap) as $entry) {
                $candidates[] = [
                    'title' => $entry['title'],
                    'url' => $entry['url'],
                    'date' => $entry['published_at'],
                    'snippet' => '',
                    'imageUrl' => null,
                ];
            }
        }

        $this->merge($candidates, $this->rss('https://www.cnnindonesia.com/rss'));
        $this->merge($candidates, $this->rss('https://www.cnbcindonesia.com/rss'));

        $unique = [];

        foreach ($candidates as $candidate) {
            $url = is_string($candidate['url'] ?? null) ? $candidate['url'] : '';

            if ($url !== '') {
                $unique[$url] = $candidate;
            }
        }

        return array_values($unique);
    }

    /**
     * @param  list<string>  $urls
     */
    private function warm(array $urls): void
    {
        $missing = array_values(array_filter($urls, fn (string $url): bool => ! array_key_exists($url, $this->cache)));

        if ($missing === []) {
            return;
        }

        try {
            foreach ($this->fetcher->fetchMany($missing, 4) as $url => $body) {
                $this->cache[$url] = $body;
            }
        } catch (\Throwable) {
            foreach ($missing as $url) {
                $this->cache[$url] = null;
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rss(string $url): array
    {
        $body = $this->cache[$url] ?? null;

        if ($body === null) {
            return [];
        }

        try {
            return $this->fetcher->candidates($body);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchPage(?string $body, string $pattern): array
    {
        if ($body === null) {
            return [];
        }

        preg_match_all($pattern, $body, $matches);

        $links = array_slice(array_values(array_unique($matches[0] ?? [])), 0, self::MAX_ARTICLE_PAGES);

        if ($links === []) {
            return [];
        }

        try {
            $bodies = $this->fetcher->fetchMany($links, 4);
        } catch (\Throwable) {
            return [];
        }

        $candidates = [];

        foreach ($links as $link) {
            $article = $bodies[$link] ?? null;

            if ($article === null) {
                continue;
            }

            $meta = $this->fetcher->articleMeta($article);

            if ($meta['title'] === '' || $meta['publishedAt'] === null) {
                continue;
            }

            $candidates[] = [
                'title' => $meta['title'],
                'url' => $link,
                'date' => $meta['publishedAt'],
                'snippet' => $meta['description'],
                'imageUrl' => $meta['imageUrl'],
            ];
        }

        return $candidates;
    }

    /**
     * @param  array<int, array<string, mixed>>  $into
     * @param  array<int, array<string, mixed>>  $items
     */
    private function merge(array &$into, array $items): void
    {
        foreach ($items as $item) {
            if (is_array($item)) {
                $into[] = $item;
            }
        }
    }
}
