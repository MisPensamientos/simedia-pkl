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
    private const ANTI_BOT_PHRASES = [
        'one moment, please',
        'just a moment',
        'checking your browser',
        'attention required',
        'enable javascript and cookies to continue',
        'verify you are human',
        'please wait while your request is being verified',
        'access denied',
    ];

    private const ANTI_BOT_HTML_MARKERS = [
        'cf-browser-verification',
        '/cdn-cgi/challenge-platform/',
        'imunify360',
        'ddos-guard',
        'hcaptcha-box',
    ];

    private const NON_CONTENT_IMAGE_PATTERNS = [
        'logo', 'icon', 'avatar', 'favicon', 'sprite', 'blank', 'placeholder', 'pixel', '1x1', 'spacer', 'loader', 'spinner',
    ];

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
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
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
     * Detects interstitial anti-bot / JS verification pages so they are never saved as article copy.
     */
    public function isAntiBotChallenge(string $title, string $caption, string $html): bool
    {
        $normalizedTitle = mb_strtolower(trim($title));
        $normalizedCaption = mb_strtolower(trim($caption));
        $shortContent = mb_strlen($normalizedCaption) < 180;

        foreach (self::ANTI_BOT_PHRASES as $phrase) {
            if ($normalizedTitle === $phrase
                || str_starts_with($normalizedTitle, $phrase)
                || ($shortContent && str_contains($normalizedCaption, $phrase))) {
                return true;
            }
        }

        if ($shortContent) {
            $lowerHtml = strtolower($html);

            foreach (self::ANTI_BOT_HTML_MARKERS as $marker) {
                if (str_contains($lowerHtml, $marker)) {
                    return true;
                }
            }
        }

        return false;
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
        foreach (['og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src'] as $metaKey) {
            $image = $meta[$metaKey] ?? null;

            if (is_string($image) && $image !== '') {
                $resolved = $this->absolute($baseUrl, $image);

                if ($resolved !== null) {
                    return $resolved;
                }
            }
        }

        foreach ($xpath->query('//link[@rel="image_src"]') ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $href = trim($link->getAttribute('href'));

            if ($href !== '') {
                $resolved = $this->absolute($baseUrl, $href);

                if ($resolved !== null) {
                    return $resolved;
                }
            }
        }

        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            $decoded = json_decode(trim($script->textContent), true);
            $found = is_array($decoded) ? $this->jsonLdImage($decoded) : null;

            if ($found !== null) {
                $resolved = $this->absolute($baseUrl, $found);

                if ($resolved !== null) {
                    return $resolved;
                }
            }
        }

        // Prefer images inside article/main/figure containers before falling back to any <img> on the page.
        $queries = [
            '//article//img',
            '//main//img',
            '//figure//img',
            '//img',
        ];

        foreach ($queries as $query) {
            $found = $this->firstUsableImage($xpath, $query, $baseUrl);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function firstUsableImage(DOMXPath $xpath, string $query, string $baseUrl): ?string
    {
        foreach ($xpath->query($query) ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $width = ctype_digit($node->getAttribute('width')) ? (int) $node->getAttribute('width') : 0;
            $height = ctype_digit($node->getAttribute('height')) ? (int) $node->getAttribute('height') : 0;

            if (($width > 0 && $width < 200) || ($height > 0 && $height < 200)) {
                continue;
            }

            $raw = $this->extractImgSource($node);

            if ($raw === null) {
                continue;
            }

            $resolved = $this->absolute($baseUrl, $raw);

            if ($resolved === null || $this->looksLikeNonContentImage($resolved, $node)) {
                continue;
            }

            return $resolved;
        }

        return null;
    }

    private function extractImgSource(DOMElement $node): ?string
    {
        foreach (['data-src', 'data-original', 'data-lazy-src', 'data-url'] as $attr) {
            $value = trim($node->getAttribute($attr));

            if ($this->isUsableImageSrc($value)) {
                return $value;
            }
        }

        foreach (['data-srcset', 'srcset'] as $attr) {
            $srcset = trim($node->getAttribute($attr));

            if ($srcset !== '') {
                $best = $this->bestFromSrcset($srcset);

                if ($best !== null && $this->isUsableImageSrc($best)) {
                    return $best;
                }
            }
        }

        $src = trim($node->getAttribute('src'));

        return $this->isUsableImageSrc($src) ? $src : null;
    }

    private function isUsableImageSrc(string $src): bool
    {
        if ($src === '' || str_starts_with(strtolower($src), 'data:')) {
            return false;
        }

        $path = strtolower((string) parse_url($src, PHP_URL_PATH));

        return ! str_ends_with($path, '.svg') && ! str_ends_with($path, '.ico');
    }

    private function bestFromSrcset(string $srcset): ?string
    {
        $bestUrl = null;
        $bestScore = -1;

        foreach (explode(',', $srcset) as $entry) {
            $parts = preg_split('/\s+/', trim($entry)) ?: [];
            $url = $parts[0] ?? '';

            if ($url === '') {
                continue;
            }

            $descriptor = $parts[1] ?? '';
            $score = 0;

            if (preg_match('/^(\d+)w$/i', $descriptor, $match) === 1) {
                $score = (int) $match[1];
            } elseif (preg_match('/^(\d+(?:\.\d+)?)x$/i', $descriptor, $match) === 1) {
                $score = (int) round((float) $match[1] * 1000);
            }

            if ($score >= $bestScore) {
                $bestScore = $score;
                $bestUrl = $url;
            }
        }

        return $bestUrl;
    }

    private function looksLikeNonContentImage(string $url, DOMElement $node): bool
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        $class = strtolower($node->getAttribute('class'));
        $id = strtolower($node->getAttribute('id'));
        $haystack = $path.' '.$class.' '.$id;

        foreach (self::NON_CONTENT_IMAGE_PATTERNS as $pattern) {
            if (str_contains($haystack, $pattern)) {
                return true;
            }
        }

        return false;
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
            if (in_array($key, ['image', 'thumbnailUrl'], true)) {
                if (is_string($entry) && $entry !== '') {
                    return $entry;
                }

                if (is_array($entry)) {
                    if (is_string($entry['url'] ?? null) && $entry['url'] !== '') {
                        return $entry['url'];
                    }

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
