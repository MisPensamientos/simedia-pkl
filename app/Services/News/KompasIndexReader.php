<?php

namespace App\Services\News;

/**
 * Reads Kompas' public index because its RSS answers 403.
 *
 * Index pages and article pages are fetched in pools; a sequential walk of fourteen pages was a
 * large part of the national refresh's wall time.
 */
final class KompasIndexReader
{
    private const MAX_PAGES = 2;

    private const MAX_ARTICLES = 12;

    public function __construct(private readonly NewsFetcher $fetcher) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function candidates(): array
    {
        $indexUrls = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $indexUrls[] = 'https://indeks.kompas.com/?page='.$page;
        }

        try {
            $indexBodies = $this->fetcher->fetchMany($indexUrls, 2);
        } catch (\Throwable) {
            return [];
        }

        $links = [];

        foreach ($indexUrls as $url) {
            $body = $indexBodies[$url] ?? null;

            if ($body === null) {
                continue;
            }

            preg_match_all(
                '/<a\b[^>]*class=["\'][^"\']*article-link[^"\']*["\'][^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',
                $body,
                $matches,
                PREG_SET_ORDER,
            );

            foreach ($matches as $match) {
                $link = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (! str_contains($link, '/read/') || str_contains($link, 'video.kompas.com')) {
                    continue;
                }

                if (! str_starts_with($link, 'http')) {
                    $link = 'https://www.kompas.com'.ltrim($link, '/');
                }

                $links[$link] = trim(strip_tags(html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            }
        }

        $links = array_slice($links, 0, self::MAX_ARTICLES, true);

        if ($links === []) {
            return [];
        }

        try {
            $articleBodies = $this->fetcher->fetchMany(array_keys($links), 4);
        } catch (\Throwable) {
            return [];
        }

        $candidates = [];

        foreach ($links as $url => $indexTitle) {
            $body = $articleBodies[$url] ?? null;
            $meta = $body === null ? [] : $this->fetcher->articleMeta($body);
            $title = $meta['title'] ?? '';
            $title = $title !== '' ? $title : ($this->title($body) ?: $indexTitle);
            $publishedAt = $meta['publishedAt'] ?? $this->time($body);

            if ($title === '' || $publishedAt === null) {
                continue;
            }

            $candidates[] = [
                'title' => $title,
                'url' => $url,
                'date' => $publishedAt,
                'snippet' => $meta['description'] ?? '',
                'imageUrl' => $meta['imageUrl'] ?? null,
            ];
        }

        return $candidates;
    }

    private function title(?string $body): string
    {
        if ($body === null) {
            return '';
        }

        if (preg_match('/<h1\b[^>]*class=["\'][^"\']*read__title[^"\']*["\'][^>]*>(.*?)<\/h1>/is', $body, $match) === 1) {
            return trim(strip_tags(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }

        return '';
    }

    private function time(?string $body): ?string
    {
        if ($body === null || preg_match('/<div\b[^>]*class=["\'][^"\']*read__time[^"\']*["\'][^>]*>(.*?)<\/div>/is', $body, $match) !== 1) {
            return null;
        }

        $text = trim(strip_tags(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $text = preg_replace('/^Kompas\.com\s*,\s*/i', '', $text) ?? $text;

        if (str_contains($text, 'Diperbarui')) {
            $text = trim(explode('Diperbarui', $text, 2)[1]);
        }

        $timestamp = strtotime($text);

        return $timestamp === false ? null : date('c', $timestamp);
    }
}
