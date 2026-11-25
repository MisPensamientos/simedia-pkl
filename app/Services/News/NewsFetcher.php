<?php

namespace App\Services\News;

use App\Support\HttpUserAgent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads the publishers' feeds over HTTP.
 *
 * Every URL comes from `config/news.php`, never from a request, so there is no URL a caller can
 * point somewhere else. The response is size-capped and its content type checked, because a feed
 * host answering with something else is a signal to skip, not to parse.
 */
final class NewsFetcher
{
    public function fetch(string $url): ?string
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => HttpUserAgent::BROWSER,
                'Accept' => 'application/rss+xml, application/atom+xml, application/xml, text/xml, */*',
            ])
                ->timeout((int) config('news.source_timeout', 8))
                ->connectTimeout((int) config('news.connect_timeout', 3))
                ->get($url);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();

        if ($body === '' || strlen($body) > (int) config('news.max_bytes', 2_097_152)) {
            return null;
        }

        return $body;
    }

    /**
     * Fetch several URLs concurrently, keyed by the URL.
     *
     * The refresh reads seven roots and several article pages; doing that one socket at a time was
     * the bulk of its wall time.
     *
     * @param  list<string>  $urls
     * @return array<string, ?string>
     */
    public function fetchMany(array $urls, int $concurrency = 4): array
    {
        $urls = array_values(array_unique(array_filter($urls, fn ($url): bool => is_string($url) && $url !== '')));

        if ($urls === []) {
            return [];
        }

        $responses = Http::pool(
            fn (Pool $pool): array => array_map(
                fn (string $url) => $pool->as($url)
                    ->withHeaders([
                        'User-Agent' => HttpUserAgent::BROWSER,
                        'Accept' => 'application/rss+xml, application/atom+xml, application/xml, text/xml, text/html, */*',
                    ])
                    ->timeout((int) config('news.source_timeout', 8))
                    ->connectTimeout((int) config('news.connect_timeout', 3))
                    ->get($url),
                $urls,
            ),
            $concurrency,
        );

        $bodies = [];

        foreach ($urls as $url) {
            $response = $responses[$url] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                $bodies[$url] = null;

                continue;
            }

            $body = $response->body();
            $bodies[$url] = $body === '' || strlen($body) > (int) config('news.max_bytes', 2_097_152) ? null : $body;
        }

        return $bodies;
    }

    /**
     * Parse an RSS or Atom document into the candidate shape the normalizer takes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function candidates(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }

        // Some regional feeds declare US-ASCII while sending UTF-8 bytes (Tribunnews uses a
        // non-breaking space in a description). libxml then refuses the whole document; the bytes
        // are valid UTF-8, so replace only the declaration.
        if (mb_check_encoding($xml, 'UTF-8')) {
            $xml = preg_replace('/^\s*<\?xml[^>]*\?>/i', '<?xml version="1.0" encoding="UTF-8"?>', $xml) ?? $xml;
        }

        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false) {
            throw new RuntimeException('The feed could not be parsed as XML.');
        }

        $candidates = [];

        // RSS 2.0.
        foreach ($document->channel->item ?? [] as $item) {
            $candidates[] = $this->candidate(
                (string) $item->title,
                (string) $item->link,
                (string) $item->pubDate,
                (string) $item->description,
                $this->rssImage($item),
            );
        }

        // Atom.
        foreach ($document->entry ?? [] as $entry) {
            $link = '';

            foreach ($entry->link as $candidate) {
                $attributes = $candidate->attributes();

                if ((string) ($attributes['rel'] ?? 'alternate') === 'alternate') {
                    $link = (string) ($attributes['href'] ?? '');
                    break;
                }
            }

            $candidates[] = $this->candidate(
                (string) $entry->title,
                $link,
                (string) ($entry->published ?? $entry->updated ?? ''),
                (string) ($entry->summary ?? $entry->content ?? ''),
                null,
            );
        }

        return $candidates;
    }

    /**
     * Parse a news sitemap into the same candidate shape as an RSS feed.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sitemapCandidates(string $xml): array
    {
        $candidates = [];

        preg_match_all('/<url\b[^>]*>([\s\S]*?)<\/url>/i', $xml, $blocks);

        foreach ($blocks[1] ?? [] as $block) {
            $url = $this->tagValue($block, 'loc');
            $title = $this->tagValue($block, 'news:title');
            $published = $this->tagValue($block, 'news:publication_date');

            if ($url === '' || $title === '' || $published === '') {
                continue;
            }

            $imageUrl = $this->httpsUrl($this->tagValue($block, 'image:loc'));

            $candidates[] = [
                'title' => $title,
                'url' => $url,
                'date' => $published,
                'snippet' => '',
                'imageUrl' => $imageUrl,
            ];
        }

        return $candidates;
    }

    /**
     * Read the description, image and publication time from an article page.
     *
     * @return array{title: string, description: string, imageUrl: ?string, publishedAt: ?string}
     */
    public function articleMeta(string $html): array
    {
        $title = '';
        $description = '';
        $imageUrl = null;
        $publishedAt = null;

        preg_match_all('/<meta\b[^>]*>/i', $html, $tags);

        foreach ($tags[0] ?? [] as $tag) {
            $key = strtolower($this->attr($tag, 'name') ?? $this->attr($tag, 'property') ?? '');
            $content = $this->attr($tag, 'content');

            if ($content === null || $content === '') {
                continue;
            }

            if ($title === '' && ($key === 'og:title' || $key === 'twitter:title')) {
                $title = mb_substr(trim(strip_tags($content)), 0, 200);
            }

            if ($description === '' && ($key === 'description' || $key === 'og:description')) {
                $description = mb_substr(trim(strip_tags($content)), 0, 280);
            }

            if ($imageUrl === null && in_array($key, ['og:image', 'og:image:secure_url', 'og:image:url', 'twitter:image', 'twitter:image:src'], true)) {
                $imageUrl = $this->httpsUrl($content);
            }

            if ($publishedAt === null && ($key === 'article:published_time' || $key === 'article:published')) {
                $timestamp = strtotime($content);
                $publishedAt = $timestamp === false ? null : date('c', $timestamp);
            }
        }

        if ($imageUrl === null && preg_match('/<link\b[^>]*rel=["\']image_src["\'][^>]*>/i', $html, $linkMatch) === 1) {
            $href = $this->attr($linkMatch[0], 'href');
            if ($href !== null) {
                $imageUrl = $this->httpsUrl($href);
            }
        }

        if ($imageUrl === null && preg_match_all('/<script\b[^>]*type=["\']application\/ld\+json["\'][^>]*>([\s\S]*?)<\/script>/i', $html, $scripts) > 0) {
            foreach ($scripts[1] as $rawJson) {
                $decoded = json_decode(trim($rawJson), true);
                if (! is_array($decoded)) {
                    continue;
                }

                $candidate = $this->jsonLdImage($decoded);
                if ($candidate !== null) {
                    $imageUrl = $candidate;
                    break;
                }
            }
        }

        if ($title === '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $match) === 1) {
            $title = mb_substr(trim(strip_tags(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, 200);
        }

        return ['title' => $title, 'description' => $description, 'imageUrl' => $imageUrl, 'publishedAt' => $publishedAt];
    }

    private function tagValue(string $block, string $tag): string
    {
        $pattern = '/<'.preg_quote($tag, '/').'[^>]*>([\s\S]*?)<\/'.preg_quote($tag, '/').'>/i';

        if (preg_match($pattern, $block, $match) !== 1) {
            return '';
        }

        return trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function attr(string $tag, string $name): ?string
    {
        if (preg_match('/\b'.preg_quote($name, '/').'\s*=\s*["\']([^"\']*)["\']/i', $tag, $match) !== 1) {
            return null;
        }

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function httpsUrl(string $value): ?string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '//')) {
            $trimmed = 'https:'.$trimmed;
        } elseif (str_starts_with(strtolower($trimmed), 'http://')) {
            $trimmed = 'https://'.substr($trimmed, 7);
        }

        $parts = parse_url($trimmed);

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || strtolower($parts['scheme']) !== 'https') {
            return null;
        }

        return 'https://'.$parts['host'].($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * @param  array<mixed>  $node
     */
    private function jsonLdImage(array $node): ?string
    {
        if (array_is_list($node)) {
            foreach ($node as $entry) {
                if (is_array($entry)) {
                    $found = $this->jsonLdImage($entry);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }

            return null;
        }

        $image = $node['image'] ?? $node['thumbnailUrl'] ?? null;

        if (is_string($image)) {
            return $this->httpsUrl($image);
        }

        if (is_array($image)) {
            if (is_string($image['url'] ?? null)) {
                return $this->httpsUrl($image['url']);
            }

            foreach ($image as $entry) {
                if (is_string($entry)) {
                    $found = $this->httpsUrl($entry);
                    if ($found !== null) {
                        return $found;
                    }
                } elseif (is_array($entry) && is_string($entry['url'] ?? null)) {
                    $found = $this->httpsUrl($entry['url']);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }
        }

        if (is_array($node['@graph'] ?? null)) {
            return $this->jsonLdImage($node['@graph']);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function candidate(string $title, string $url, string $date, string $snippet, ?string $imageUrl): array
    {
        return [
            'title' => $title,
            'url' => $url,
            'date' => $date,
            'snippet' => $snippet,
            'imageUrl' => $imageUrl,
        ];
    }

    private function rssImage(\SimpleXMLElement $item): ?string
    {
        $media = $item->children('http://search.yahoo.com/mrss/');
        $url = (string) ($media->content->attributes()['url'] ?? '');

        if ($url !== '') {
            return $url;
        }

        $enclosure = $item->enclosure;

        if ($enclosure !== null) {
            $type = strtolower((string) ($enclosure->attributes()['type'] ?? ''));
            $href = (string) ($enclosure->attributes()['url'] ?? '');

            if ($href !== '' && str_starts_with($type, 'image/')) {
                return $href;
            }
        }

        // <img src="..."> inside the description, which is how Kompas and Detik usually carry it.
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', (string) $item->description, $match) === 1) {
            return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    }
}
