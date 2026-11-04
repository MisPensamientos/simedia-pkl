<?php

namespace App\Services\News;

/**
 * Reads the Narasi TV public news sitemap.
 *
 * Narasi is not covered by the scrapers the other publishers provide, so the refresh reads its
 * sitemap directly. Ported from `narvia-v1-fe/src/lib/narvia-news-narasi.ts`.
 */
final class NarasiSitemapParser
{
    /**
     * @return array<int, array{title: string, url: string, published_at: string}>
     */
    public function parse(string $xml): array
    {
        $entries = [];

        preg_match_all('/<url\b[^>]*>([\s\S]*?)<\/url>/i', $xml, $blocks);

        foreach ($blocks[1] ?? [] as $block) {
            $url = $this->tagValue($block, 'loc');
            $title = $this->tagValue($block, 'news:title');
            $publishedAt = $this->tagValue($block, 'news:publication_date');

            if ($url === '' || $title === '' || $publishedAt === '' || ! $this->isArticleUrl($url)) {
                continue;
            }

            $timestamp = strtotime($publishedAt);

            if ($timestamp === false) {
                continue;
            }

            $entries[] = [
                'title' => $title,
                'url' => $url,
                'published_at' => date('c', $timestamp),
            ];
        }

        usort($entries, fn (array $a, array $b): int => strtotime($b['published_at']) <=> strtotime($a['published_at']));

        return $entries;
    }

    /**
     * Narrow a sitemap entry to one article: `/read/<year>/<month>/<day>/<slug>`.
     */
    public function isArticleUrl(string $value): bool
    {
        $parts = parse_url(trim($value));

        if ($parts === false || ! isset($parts['host'], $parts['path'])) {
            return false;
        }

        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';

        if ($scheme !== 'https' && $scheme !== 'http') {
            return false;
        }

        $host = strtolower((string) preg_replace('/^www\./', '', $parts['host']));

        if ($host !== 'narasi.tv') {
            return false;
        }

        $segments = array_values(array_filter(explode('/', $parts['path']), fn (string $segment): bool => $segment !== ''));

        return ($segments[0] ?? null) === 'read' && count($segments) >= 3;
    }

    private function tagValue(string $block, string $tag): string
    {
        $pattern = '/<'.preg_quote($tag, '/').'[^>]*>([\s\S]*?)<\/'.preg_quote($tag, '/').'>/i';

        if (preg_match($pattern, $block, $match) !== 1) {
            return '';
        }

        $text = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/', ' ', strip_tags($text)));
    }
}
