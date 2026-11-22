<?php

namespace App\Services\Sentiment;

use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Media\MediaImporter;
use App\Services\Media\UrlSafetyGuard;
use App\Services\Media\YtDlpMediaExtractor;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Reads one pasted post from a social platform or an ordinary web page.
 *
 * Social links go through yt-dlp first; a public page that yt-dlp cannot read falls back to the
 * same OpenGraph parser used for news pages. A cover is a best-effort extra: a 403 on the thumbnail
 * must not throw away a usable caption and verdict.
 */
final class SentimentPostScraper
{
    private const MAX_HTML_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly UrlSafetyGuard $guard,
        private readonly YtDlpMediaExtractor $ytDlp,
        private readonly MediaImporter $importer,
        private readonly ?ApifyInstagramClient $apify = null,
    ) {}

    public function scrape(string $url): ScrapedPostData
    {
        $this->guard->assertPublic($url);
        $url = $this->unwrapUrl($url);
        $this->guard->assertPublic($url);
        $platform = $this->platform($url);

        if ($platform === 'instagram') {
            $path = (string) parse_url($url, PHP_URL_PATH);

            if (preg_match('#^/(p|reel|tv)/#', $path) === 1) {
                if (! str_starts_with($path, '/p/')) {
                    try {
                        return $this->fromYtDlp($url);
                    } catch (Throwable) {
                        // Photos and carousels need Apify; Reels use it only as a fallback.
                    }
                }

                try {
                    return $this->fromApifyInstagram($url);
                } catch (Throwable $exception) {
                    throw ValidationException::withMessages([
                        'url' => 'The Instagram post could not be read. Check that the post is public and Apify is configured.',
                    ]);
                }
            }

            throw ValidationException::withMessages([
                'url' => 'The Instagram post could not be read. Check that the post is public and Apify is configured.',
            ]);
        }

        if ($this->ytDlp->supports($url)) {
            try {
                return $this->fromYtDlp($url);
            } catch (Throwable) {
                if (in_array($platform, ['tiktok', 'youtube', 'x', 'vimeo'], true)) {
                    try {
                        return $this->fromOEmbed($url, $platform);
                    } catch (Throwable) {
                        // Continue to the page parser; a public page may still carry OpenGraph.
                    }
                }

                return $this->fromHtml($url);
            }
        }

        return $this->fromHtml($url);
    }

    private function fromApifyInstagram(string $url): ScrapedPostData
    {
        $client = $this->apify ?? app(ApifyInstagramClient::class);
        $item = $client->fetchPostByUrl($url);

        if (! is_array($item)) {
            throw new RuntimeException('The Instagram post returned no data.');
        }

        $caption = $this->text($item['caption'] ?? null);

        if ($caption === '') {
            throw new RuntimeException('The Instagram post has no readable caption.');
        }

        $shortCode = $this->text($item['shortCode'] ?? null) ?: substr($this->urlHash($url), 0, 16);
        $displayUrl = $this->text($item['displayUrl'] ?? null);
        $type = $this->text($item['type'] ?? null) ?: 'Image';
        $cover = $displayUrl === '' ? ['urls' => [], 'width' => null, 'height' => null] : $this->cover($displayUrl, $url);
        $firstChild = is_array($item['childPosts'][0] ?? null) ? $item['childPosts'][0] : [];
        $aspect = self::classifyAspect(
            $cover['width'] ?? $this->positiveInt($item['dimensionsWidth'] ?? $firstChild['dimensionsWidth'] ?? null),
            $cover['height'] ?? $this->positiveInt($item['dimensionsHeight'] ?? $firstChild['dimensionsHeight'] ?? null),
        );

        return new ScrapedPostData(
            platform: 'instagram',
            url: 'https://www.instagram.com/'.(str_contains($url, '/reel/') ? 'reel' : (str_contains($url, '/tv/') ? 'tv' : 'p')).'/'.$shortCode.'/',
            urlHash: $this->urlHash($url),
            shortCode: $shortCode,
            author: $this->text($item['ownerUsername'] ?? null),
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: $this->integer($item['likesCount'] ?? null),
            comments: $this->integer($item['commentsCount'] ?? null),
            type: $type === 'Sidecar' ? 'Carousel' : $type,
            slideCount: is_array($item['childPosts'] ?? null) ? max(1, count($item['childPosts'])) : 1,
            imageUrls: $cover['urls'],
            publishedAt: $this->timestamp($item['timestamp'] ?? null),
            aspect: $aspect,
        );
    }

    private function fromOEmbed(string $url, string $platform): ScrapedPostData
    {
        $endpoint = match ($platform) {
            'tiktok' => 'https://www.tiktok.com/oembed?url=',
            'x' => 'https://publish.twitter.com/oembed?url=',
            'youtube' => 'https://www.youtube.com/oembed?url=',
            'vimeo' => 'https://vimeo.com/api/oembed.json?url=',
            default => throw new RuntimeException('No oEmbed endpoint for this platform.'),
        };

        $response = $this->guard->getFollowingSafeRedirects($endpoint.rawurlencode($url), 15, 5, [
            'User-Agent' => 'Mozilla/5.0 (compatible; SimediaSentimentScraper/1.0)',
            'Accept' => 'application/json',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('The public oEmbed endpoint refused the post.');
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('The public oEmbed endpoint returned no object.');
        }

        $title = $this->text($data['title'] ?? null);
        $html = $this->text($data['html'] ?? null);
        $caption = $title !== '' ? $title : trim(strip_tags($html));
        $caption = html_entity_decode($caption, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($caption === '') {
            throw new RuntimeException('The public oEmbed endpoint returned no caption.');
        }

        $thumbnail = $this->text($data['thumbnail_url'] ?? null);
        $cover = $thumbnail === '' ? ['urls' => [], 'width' => null, 'height' => null] : $this->cover($thumbnail, $url);
        $aspect = self::classifyAspect(
            $cover['width'] ?? $this->positiveInt($data['thumbnail_width'] ?? $data['width'] ?? null),
            $cover['height'] ?? $this->positiveInt($data['thumbnail_height'] ?? $data['height'] ?? null),
        );

        return new ScrapedPostData(
            platform: $platform,
            url: $url,
            urlHash: $this->urlHash($url),
            shortCode: substr($this->urlHash($url), 0, 16),
            author: $this->text($data['author_name'] ?? null),
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: 0,
            comments: 0,
            type: $platform === 'x' ? 'Image' : 'Video',
            slideCount: 1,
            imageUrls: $cover['urls'],
            publishedAt: null,
            aspect: $aspect,
        );
    }

    private function unwrapUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return $url;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $path = (string) ($parts['path'] ?? '');

        if ($path !== '/imgres'
            || ($host !== 'google.com'
                && ! str_ends_with($host, '.google.com')
                && preg_match('/^google\.(?:co\.)?[a-z]{2,3}$/', $host) !== 1)) {
            return $url;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        $target = $query['imgrefurl'] ?? null;

        if (! is_string($target) || filter_var($target, FILTER_VALIDATE_URL) === false) {
            return $url;
        }

        $scheme = strtolower((string) parse_url($target, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return $url;
        }

        $this->guard->assertPublic($target);

        return $target;
    }

    private function fromYtDlp(string $url): ScrapedPostData
    {
        $result = Process::timeout((int) config('services.yt_dlp.inspect_timeout', 25))->run([
            (string) config('services.yt_dlp.path', 'yt-dlp'),
            '--dump-single-json',
            '--no-download',
            '--no-playlist',
            '--socket-timeout',
            '15',
            $url,
        ]);

        if (! $result->successful()) {
            throw new RuntimeException('The social post could not be read.');
        }

        $decoded = json_decode(trim($result->output()), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('The social post returned no data.');
        }

        $entry = $decoded;

        if (isset($decoded['entries']) && is_array($decoded['entries'])) {
            $entry = $decoded['entries'][0] ?? null;
        }

        if (! is_array($entry)) {
            throw new RuntimeException('The social post returned no entry.');
        }

        $title = $this->text($entry['title'] ?? null);
        $description = $this->text($entry['description'] ?? null);
        $caption = trim(implode("\n\n", array_filter([$title, $description], static fn (string $part): bool => $part !== '')));

        if ($caption === '') {
            throw ValidationException::withMessages([
                'url' => 'The link contains no readable caption or text to analyze.',
            ]);
        }

        $pageUrl = $this->text($entry['webpage_url'] ?? null) ?: $url;
        $thumbnail = $this->text($entry['thumbnail'] ?? null);
        $ext = strtolower($this->text($entry['ext'] ?? null));
        $type = in_array($ext, ['mp4', 'mov', 'webm', 'mkv'], true) ? 'Video' : 'Image';
        $cover = $this->cover($thumbnail, $pageUrl);
        $aspect = self::classifyAspect(
            $cover['width'] ?? $this->positiveInt($entry['width'] ?? null),
            $cover['height'] ?? $this->positiveInt($entry['height'] ?? null),
            is_numeric($entry['aspect_ratio'] ?? null) ? (float) $entry['aspect_ratio'] : null,
        );

        return new ScrapedPostData(
            platform: $this->platform($url),
            url: $pageUrl,
            urlHash: $this->urlHash($pageUrl),
            shortCode: $this->text($entry['id'] ?? $entry['display_id'] ?? null) ?: substr($this->urlHash($pageUrl), 0, 16),
            author: $this->text($entry['uploader'] ?? $entry['channel'] ?? $entry['creator'] ?? null),
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: $this->integer($entry['like_count'] ?? null),
            comments: $this->integer($entry['comment_count'] ?? null),
            type: $type,
            slideCount: 1,
            imageUrls: $cover['urls'],
            publishedAt: $this->timestamp($entry['timestamp'] ?? $entry['upload_date'] ?? null),
            aspect: $aspect,
        );
    }

    private function fromHtml(string $url): ScrapedPostData
    {
        $response = $this->guard->getFollowingSafeRedirects($url, 15, 5, [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Accept' => 'text/html,application/xhtml+xml',
        ]);

        if (! $response->successful()) {
            throw ValidationException::withMessages(['url' => 'The page could not be read.']);
        }

        $declared = $response->header('Content-Length');

        if (is_numeric($declared) && (int) $declared > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages(['url' => 'The page is too large to inspect.']);
        }

        $body = $response->body();

        if (strlen($body) > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages(['url' => 'The page is too large to inspect.']);
        }

        $finalUrl = (string) ($response->effectiveUri() ?? $url);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($body, LIBXML_NOWARNING | LIBXML_NOERROR);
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

        $title = $meta['og:title'] ?? $meta['twitter:title'] ?? $this->text($document->getElementsByTagName('title')->item(0)?->textContent);
        $description = $meta['og:description'] ?? $meta['description'] ?? '';
        $article = $this->articleText($xpath);
        $caption = $description !== '' ? $description : ($article !== '' ? $article : $title);

        if (trim($title) === '' && trim($caption) === '') {
            throw ValidationException::withMessages([
                'url' => 'The link contains no readable caption or text to analyze.',
            ]);
        }

        $image = $this->bestHtmlImage($meta, $xpath, $finalUrl);
        $site = $meta['og:site_name'] ?? (string) parse_url($finalUrl, PHP_URL_HOST);
        $platform = $this->platform($finalUrl);
        $cover = $image === null ? ['urls' => [], 'width' => null, 'height' => null] : $this->cover($image, $finalUrl);
        $imageUrls = $cover['urls'];
        $aspect = self::classifyAspect(
            $cover['width'] ?? $this->positiveInt($meta['og:image:width'] ?? null),
            $cover['height'] ?? $this->positiveInt($meta['og:image:height'] ?? null),
        );
        $caption = trim($caption);

        if ($this->isShellOnly($caption, $finalUrl, $platform, $imageUrls)) {
            throw ValidationException::withMessages([
                'url' => 'The post could not be read. It may be private or require a login.',
            ]);
        }

        return new ScrapedPostData(
            platform: $platform,
            url: $finalUrl,
            urlHash: $this->urlHash($finalUrl),
            shortCode: substr($this->urlHash($finalUrl), 0, 16),
            author: $site,
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: 0,
            comments: 0,
            type: 'Article',
            slideCount: 1,
            imageUrls: $imageUrls,
            publishedAt: $this->timestamp($meta['article:published_time'] ?? null),
            aspect: $aspect,
        );
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function bestHtmlImage(array $meta, DOMXPath $xpath, string $baseUrl): ?string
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

    /**
     * @param  list<string>  $imageUrls
     */
    private function isShellOnly(string $caption, string $url, string $platform, array $imageUrls): bool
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

    /**
     * Map media pixel dimensions (or a pre-computed width/height ratio) to the closest card ratio.
     */
    public static function classifyAspect(?int $width, ?int $height, ?float $ratio = null): ?string
    {
        $resolved = $ratio;

        if ($width !== null && $width > 0 && $height !== null && $height > 0) {
            $resolved = $width / $height;
        }

        if ($resolved === null || $resolved <= 0) {
            return null;
        }

        if ($resolved < 0.68) {
            return '9/16';
        }

        if ($resolved < 0.90) {
            return '4/5';
        }

        if ($resolved <= 1.25) {
            return '1/1';
        }

        return '16/9';
    }

    /**
     * @return array{urls: list<string>, width: ?int, height: ?int}
     */
    private function cover(?string $url, string $sourceUrl): array
    {
        if ($url === null || $url === '') {
            return ['urls' => [], 'width' => null, 'height' => null];
        }

        try {
            $imported = $this->importer->import($url, $sourceUrl, 'image', 'http');

            return [
                'urls' => [$imported['public_url'] ?: $imported['url']],
                'width' => $imported['width'] ?? null,
                'height' => $imported['height'] ?? null,
            ];
        } catch (Throwable) {
            return ['urls' => [], 'width' => null, 'height' => null];
        }
    }

    /**
     * @return list<string>
     */
    private function hashtags(string $caption): array
    {
        preg_match_all('/#([\p{L}\p{N}_]+)/u', $caption, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    private function platform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        return match (true) {
            $host === 'instagram.com' || str_ends_with($host, '.instagram.com') => 'instagram',
            $host === 'tiktok.com' || str_ends_with($host, '.tiktok.com') => 'tiktok',
            $host === 'youtube.com' || str_ends_with($host, '.youtube.com') || $host === 'youtu.be' => 'youtube',
            $host === 'x.com' || str_ends_with($host, '.x.com') || $host === 'twitter.com' || str_ends_with($host, '.twitter.com') => 'x',
            $host === 'facebook.com' || str_ends_with($host, '.facebook.com') || $host === 'fb.watch' => 'facebook',
            $host === 'threads.net' || str_ends_with($host, '.threads.net') => 'threads',
            $host === 'vimeo.com' || str_ends_with($host, '.vimeo.com') => 'vimeo',
            default => 'web',
        };
    }

    private function urlHash(string $url): string
    {
        return hash('sha256', strtok($url, '#') ?: $url);
    }

    private function timestamp(mixed $value): ?string
    {
        if (is_numeric($value)) {
            return CarbonImmutable::createFromTimestamp((int) $value)->toIso8601String();
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{8}$/', $value) === 1) {
                return CarbonImmutable::createFromFormat('Ymd', $value)->startOfDay()->toIso8601String();
            }

            return CarbonImmutable::parse($value)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 0;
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
