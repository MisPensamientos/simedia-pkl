<?php

namespace App\Services\Media;

use App\Services\Search\KeenableClient;
use App\Support\HttpUserAgent;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Validation\ValidationException;

/**
 * Pulls media candidates from an ordinary web page.
 *
 * Metadata is preferred over body images because it usually names the page's own hero or video.
 * Every URL is made absolute before it leaves this class; SVGs and data URIs are rejected.
 */
final class HtmlMediaExtractor
{
    private const MAX_BODY_BYTES = 5 * 1024 * 1024;

    private const MAX_ITEMS = 24;

    private const MIN_IMAGE_EDGE = 200;

    private ?string $lastSourceLabel = null;

    public function __construct(
        private readonly UrlSafetyGuard $guard,
        private readonly ?NewsMediaResolver $mediaResolver = null,
        private readonly ?KeenableClient $keenable = null,
    ) {}

    public function lastSourceLabel(): ?string
    {
        return $this->lastSourceLabel;
    }

    /**
     * @return list<ScrapedMediaItem>
     */
    public function extract(string $url): array
    {
        $this->lastSourceLabel = null;

        $response = $this->guard->getFollowingSafeRedirects($url, 15, 5, [
            'User-Agent' => HttpUserAgent::MEDIA_SCRAPER,
            'Accept' => 'text/html,application/xhtml+xml',
        ]);

        if (! $response->successful()) {
            $keenableItems = $this->extractViaKeenable($url);

            if ($keenableItems !== []) {
                return $keenableItems;
            }

            throw ValidationException::withMessages([
                'url' => 'The page could not be read.',
            ]);
        }

        $baseUrl = (string) ($response->effectiveUri() ?? $url);
        $declaredLength = $response->header('Content-Length');

        if (is_numeric($declaredLength) && (int) $declaredLength > self::MAX_BODY_BYTES) {
            throw ValidationException::withMessages([
                'url' => 'The page is too large to inspect.',
            ]);
        }

        $body = $response->body();

        if (strlen($body) > self::MAX_BODY_BYTES) {
            throw ValidationException::withMessages([
                'url' => 'The page is too large to inspect.',
            ]);
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($body, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $candidates = [];
        $seen = [];

        $add = function (string $rawUrl, string $kind, ?int $width = null, ?int $height = null) use ($baseUrl, &$candidates, &$seen): void {
            $absolute = $this->absolute($baseUrl, $rawUrl);

            if ($absolute === null || isset($seen[$absolute])) {
                return;
            }

            $seen[$absolute] = true;
            $candidates[] = new ScrapedMediaItem(
                kind: $kind,
                url: $absolute,
                import_mode: 'http',
                preview_url: $absolute,
                width: $width,
                height: $height,
            );
        };

        foreach ($xpath->query('//meta') ?: [] as $meta) {
            if (! $meta instanceof DOMElement) {
                continue;
            }

            $key = strtolower($meta->getAttribute('property') ?: $meta->getAttribute('name'));
            $content = trim($meta->getAttribute('content'));

            if ($content === '') {
                continue;
            }

            if ($this->lastSourceLabel === null && in_array($key, ['og:site_name', 'application-name', 'twitter:site'], true)) {
                $this->lastSourceLabel = mb_substr($content, 0, 100);
            }

            if (in_array($key, ['og:image', 'og:image:url', 'og:image:secure_url', 'twitter:image', 'twitter:image:src'], true)) {
                $add($content, 'image');
            }

            if (in_array($key, ['og:video', 'og:video:url', 'twitter:player:stream'], true)) {
                $add($content, 'video');
            }
        }

        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            $decoded = json_decode(trim($script->textContent), true);

            if (! is_array($decoded)) {
                continue;
            }

            foreach ($this->jsonLdImages($decoded) as $image) {
                $add($image, 'image');
            }
        }

        foreach ($xpath->query('//video[@src]') ?: [] as $video) {
            if ($video instanceof DOMElement) {
                $add($video->getAttribute('src'), 'video');
            }
        }

        foreach ($xpath->query('//video/source[@src]') ?: [] as $source) {
            if ($source instanceof DOMElement) {
                $add($source->getAttribute('src'), 'video');
            }
        }

        foreach ($xpath->query('//img') ?: [] as $image) {
            if (! $image instanceof DOMElement) {
                continue;
            }

            $width = ctype_digit($image->getAttribute('width')) ? (int) $image->getAttribute('width') : null;
            $height = ctype_digit($image->getAttribute('height')) ? (int) $image->getAttribute('height') : null;

            if (($width !== null && $width < self::MIN_IMAGE_EDGE)
                || ($height !== null && $height < self::MIN_IMAGE_EDGE)) {
                continue;
            }

            $largest = $this->largestSrcset($image->getAttribute('data-srcset') ?: $image->getAttribute('srcset'));

            if ($largest !== null) {
                $add($largest, 'image', $width, $height);
            }

            foreach (['data-src', 'data-lazy-src', 'data-original', 'data-full-url', 'src'] as $attr) {
                $src = trim($image->getAttribute($attr));

                if ($src !== '') {
                    $add($src, 'image', $width, $height);
                }
            }
        }

        if ($candidates === []) {
            $keenableItems = $this->extractViaKeenable($baseUrl);

            if ($keenableItems !== []) {
                return $keenableItems;
            }
        }

        return array_slice($candidates, 0, self::MAX_ITEMS);
    }

    /**
     * @return list<ScrapedMediaItem>
     */
    private function extractViaKeenable(string $url): array
    {
        $client = $this->keenable ?? app(KeenableClient::class);

        if (! $client->isConfigured()) {
            return [];
        }

        try {
            $fetched = $client->fetchBatch([$url], maxChars: 600, images: 15, maxAgeHours: 0.0);
        } catch (\Throwable) {
            return [];
        }

        $entry = $fetched[$url] ?? (count($fetched) > 0 ? array_values($fetched)[0] : null);

        if (! is_array($entry)) {
            return [];
        }

        $resolver = $this->mediaResolver ?? app(NewsMediaResolver::class);
        $urls = $resolver->extractImagesFromKeenableEntry($entry, $url);

        return array_map(
            static fn (string $imageUrl): ScrapedMediaItem => new ScrapedMediaItem(
                kind: 'image',
                url: $imageUrl,
                import_mode: 'http',
                preview_url: $imageUrl,
                width: null,
                height: null,
            ),
            $urls,
        );
    }

    private function absolute(string $base, string $raw): ?string
    {
        $raw = trim($raw);

        if ($raw === '' || str_starts_with(strtolower($raw), 'data:')) {
            return null;
        }

        if (str_contains(strtolower((string) parse_url($raw, PHP_URL_PATH)), '.svg')) {
            return null;
        }

        try {
            $uri = UriResolver::resolve(new Uri($base), new Uri($raw));
        } catch (\Throwable) {
            return null;
        }

        $scheme = strtolower($uri->getScheme());

        if (! in_array($scheme, ['http', 'https'], true) || $uri->getHost() === '') {
            return null;
        }

        return ($this->mediaResolver ?? app(NewsMediaResolver::class))->upscaleUrl((string) $uri);
    }

    /**
     * @param  array<mixed>  $value
     * @return list<string>
     */
    private function jsonLdImages(array $value): array
    {
        $images = [];

        foreach ($value as $key => $entry) {
            if ($key === 'image') {
                foreach ($this->flattenJsonLd($entry) as $image) {
                    $images[] = $image;
                }

                continue;
            }

            if (is_array($entry)) {
                foreach ($this->jsonLdImages($entry) as $image) {
                    $images[] = $image;
                }
            }
        }

        return array_values(array_unique($images));
    }

    /**
     * @return list<string>
     */
    private function flattenJsonLd(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $images = [];

        foreach ($value as $entry) {
            foreach ($this->flattenJsonLd($entry) as $image) {
                $images[] = $image;
            }
        }

        return $images;
    }

    private function largestSrcset(string $srcset): ?string
    {
        $best = null;
        $bestWeight = -1;

        foreach (explode(',', $srcset) as $candidate) {
            $parts = preg_split('/\s+/', trim($candidate));

            if (! is_array($parts) || $parts === [] || $parts[0] === '') {
                continue;
            }

            $weight = 1;
            $descriptor = $parts[1] ?? '';

            if (preg_match('/^(\d+)w$/', $descriptor, $matches)) {
                $weight = (int) $matches[1];
            } elseif (preg_match('/^([\d.]+)x$/', $descriptor, $matches)) {
                $weight = (int) round((float) $matches[1] * 1000);
            }

            if ($weight > $bestWeight) {
                $best = $parts[0];
                $bestWeight = $weight;
            }
        }

        return $best;
    }
}
