<?php

namespace App\Services\Sentiment;

use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Throwable;

/**
 * Extracts OpenGraph metadata, JSON-LD / DOM hero images, and article text from raw HTML pages.
 */
final class HtmlPostExtractor
{
    /**
     * @return array{
     *     title: string,
     *     caption: string,
     *     site: string,
     *     image: ?string,
     *     image_width: ?int,
     *     image_height: ?int,
     *     published_time: ?string
     * }
     */
    public function parse(string $html, string $finalUrl): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        $meta = [];

        foreach ($xpath->query('//meta') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $key = strtolower($node->getAttribute('property') ?: $node->getAttribute('name'));
            $value = trim($node->getAttribute('content'));

            if ($key !== '' && $value !== '' && ! isset($meta[$key])) {
                $meta[$key] = $value;
            }
        }

        $title = $meta['og:title']
            ?? $meta['twitter:title']
            ?? $this->text($document->getElementsByTagName('title')->item(0)?->textContent);
        $description = $meta['og:description'] ?? $meta['description'] ?? '';
        $article = $this->articleText($xpath);
        $caption = $description !== '' ? $description : ($article !== '' ? $article : $title);

        return [
            'title' => trim($title),
            'caption' => trim($caption),
            'site' => $meta['og:site_name'] ?? (string) parse_url($finalUrl, PHP_URL_HOST),
            'image' => $this->bestImage($meta, $xpath, $finalUrl),
            'image_width' => $this->positiveInt($meta['og:image:width'] ?? null),
            'image_height' => $this->positiveInt($meta['og:image:height'] ?? null),
            'published_time' => $meta['article:published_time'] ?? null,
        ];
    }

    /**
     * @param  list<string>  $imageUrls
     */
    public function isShellOnly(string $caption, string $url, array $imageUrls): bool
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $caption) ?? ''));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $plain = trim(preg_replace('/[^a-z0-9.]+/', ' ', $text) ?? '');
        $names = [
            'instagram', 'tiktok', 'x', 'twitter', 'facebook', 'threads', 'youtube', 'vimeo',
            'instagram.com', 'www.instagram.com', 'tiktok.com', 'www.tiktok.com', 'x.com', 'www.x.com',
            'twitter.com', 'www.twitter.com', 'facebook.com', 'www.facebook.com', 'threads.net', 'www.threads.net',
            'youtube.com', 'www.youtube.com', 'vimeo.com', 'www.vimeo.com',
        ];

        if ($plain === '' || in_array($plain, [...$names, $host, 'www.'.$host], true)) {
            return true;
        }

        return mb_strlen($text) < 15 && $imageUrls === [];
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function bestImage(array $meta, DOMXPath $xpath, string $baseUrl): ?string
    {
        $image = $meta['og:image'] ?? $meta['twitter:image'] ?? null;

        if (is_string($image) && $image !== '') {
            return $this->absolute($baseUrl, $image);
        }

        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            $decoded = json_decode(trim($script->textContent), true);
            $found = is_array($decoded) ? $this->jsonLdImage($decoded) : null;

            if ($found !== null) {
                return $this->absolute($baseUrl, $found);
            }
        }

        foreach ($xpath->query('//img') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $src = trim($node->getAttribute('src'));
            $width = ctype_digit($node->getAttribute('width')) ? (int) $node->getAttribute('width') : 0;
            $height = ctype_digit($node->getAttribute('height')) ? (int) $node->getAttribute('height') : 0;

            if ($src === '' || str_starts_with(strtolower($src), 'data:') || str_contains(strtolower((string) parse_url($src, PHP_URL_PATH)), '.svg')) {
                continue;
            }

            if (($width > 0 && $width < 200) || ($height > 0 && $height < 200)) {
                continue;
            }

            return $this->absolute($baseUrl, $src);
        }

        return null;
    }

    private function absolute(string $base, string $raw): ?string
    {
        try {
            $uri = UriResolver::resolve(new Uri($base), new Uri(trim($raw)));
        } catch (Throwable) {
            return null;
        }

        return in_array(strtolower($uri->getScheme()), ['http', 'https'], true) && $uri->getHost() !== ''
            ? (string) $uri
            : null;
    }

    /**
     * @param  array<mixed>  $value
     */
    private function jsonLdImage(array $value): ?string
    {
        foreach ($value as $key => $entry) {
            if ($key === 'image') {
                if (is_string($entry) && $entry !== '') {
                    return $entry;
                }

                if (is_array($entry)) {
                    foreach ($entry as $candidate) {
                        if (is_string($candidate) && $candidate !== '') {
                            return $candidate;
                        }

                        if (is_array($candidate)) {
                            $found = $candidate['url'] ?? null;

                            if (is_string($found) && $found !== '') {
                                return $found;
                            }
                        }
                    }
                }
            }

            if (is_array($entry)) {
                $found = $this->jsonLdImage($entry);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function articleText(DOMXPath $xpath): string
    {
        $paragraphs = [];

        foreach ($xpath->query('//article//p') ?: [] as $node) {
            $text = $this->text($node->textContent);

            if ($text !== '') {
                $paragraphs[] = $text;
            }
        }

        if ($paragraphs === []) {
            foreach ($xpath->query('//p') ?: [] as $node) {
                $text = $this->text($node->textContent);

                if ($text !== '') {
                    $paragraphs[] = $text;
                }
            }
        }

        return mb_substr(implode("\n\n", array_slice($paragraphs, 0, 12)), 0, 4000);
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function positiveInt(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
