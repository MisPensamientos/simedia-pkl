<?php

namespace App\Services\Sentiment;

use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Media\MediaImporter;
use App\Services\Media\NewsMediaResolver;
use App\Services\Media\UrlSafetyGuard;
use App\Services\Media\YtDlpMediaExtractor;
use App\Services\Search\KeenableClient;
use App\Support\HttpUserAgent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Reads one pasted post from a social platform or an ordinary web page.
 *
 * Fast paths run first: oEmbed for YouTube/TikTok/X/Vimeo and Apify for Instagram, falling back to
 * yt-dlp with lightweight metadata flags and finally the OpenGraph HTML parser. When `$deferMedia`
 * is true, remote thumbnail/video URLs are handed back so a queued job mirrors them asynchronously.
 */
final class SentimentPostScraper
{
    private const MAX_HTML_BYTES = 5 * 1024 * 1024;

    private const OEMBED_PLATFORMS = ['tiktok', 'youtube', 'x', 'vimeo'];

    public function __construct(
        private readonly UrlSafetyGuard $guard,
        private readonly YtDlpMediaExtractor $ytDlp,
        private readonly MediaImporter $importer,
        private readonly ?ApifyInstagramClient $apify = null,
        private readonly ?HtmlPostExtractor $htmlExtractor = null,
        private readonly ?KeenableClient $keenable = null,
        private readonly ?NewsMediaResolver $mediaResolver = null,
    ) {}

    public function normalizeUrl(string $url): string
    {
        $this->guard->assertPublic($url);
        $url = $this->unwrapUrl($url);
        $this->guard->assertPublic($url);

        return $url;
    }

    public function urlHashFor(string $url): string
    {
        return hash('sha256', strtok($url, '#') ?: $url);
    }

    public function scrape(string $url, bool $deferMedia = false): ScrapedPostData
    {
        $url = $this->normalizeUrl($url);
        $platform = $this->platform($url);

        if ($platform === 'instagram') {
            $path = (string) parse_url($url, PHP_URL_PATH);

            if (preg_match('#^/(p|reel|tv)/#', $path) === 1) {
                try {
                    return $this->fromApifyInstagram($url, $deferMedia);
                } catch (Throwable) {
                    if (! str_starts_with($path, '/p/')) {
                        try {
                            return $this->fromYtDlp($url, $deferMedia);
                        } catch (Throwable) {
                            // Fall through to the standard Instagram error below.
                        }
                    }

                    throw ValidationException::withMessages([
                        'url' => 'The Instagram post could not be read. Check that the post is public and Apify is configured.',
                    ]);
                }
            }

            throw ValidationException::withMessages([
                'url' => 'The Instagram post could not be read. Check that the post is public and Apify is configured.',
            ]);
        }

        if (in_array($platform, self::OEMBED_PLATFORMS, true)) {
            try {
                return $this->fromOEmbed($url, $platform, $deferMedia);
            } catch (Throwable) {
                // Fall back to yt-dlp or HTML when oEmbed is unavailable or lacks a caption.
            }
        }

        if ($this->ytDlp->supports($url)) {
            try {
                return $this->fromYtDlp($url, $deferMedia);
            } catch (Throwable) {
                return $this->fromHtml($url, $deferMedia);
            }
        }

        return $this->fromHtml($url, $deferMedia);
    }

    private function fromApifyInstagram(string $url, bool $deferMedia): ScrapedPostData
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

        $shortCode = $this->text($item['shortCode'] ?? null) ?: substr($this->urlHashFor($url), 0, 16);
        $displayUrl = $this->text($item['displayUrl'] ?? null);
        $type = $this->text($item['type'] ?? null) ?: 'Image';
        $directVideoUrl = $this->text($item['videoUrl'] ?? null);
        $isVideo = ($type === 'Video' || $type === 'Reels') && $directVideoUrl !== '';

        /** @var list<array{type: 'image'|'video', url: string, cover_url: ?string}> $mediaItems */
        $mediaItems = [];

        if ($deferMedia) {
            $cover = ['urls' => $displayUrl !== '' ? [$displayUrl] : [], 'width' => null, 'height' => null];
            $videoUrl = null;
            $pendingCoverUrl = $displayUrl !== '' ? $displayUrl : null;
            $pendingVideoUrl = $isVideo ? $directVideoUrl : null;
            $pendingVideoMode = $isVideo ? 'http' : null;
        } else {
            $cover = $displayUrl === '' ? ['urls' => [], 'width' => null, 'height' => null] : $this->cover($displayUrl, $url);
            $videoUrl = $isVideo ? $this->video($directVideoUrl, $url, 'http') : null;
            $pendingCoverUrl = null;
            $pendingVideoUrl = null;
            $pendingVideoMode = null;

            if (! $isVideo && is_array($item['childPosts'] ?? null) && count($item['childPosts']) > 1) {
                $childUrls = [];

                foreach (array_slice($item['childPosts'], 0, 5) as $child) {
                    if (! is_array($child)) {
                        continue;
                    }

                    $childDisplay = $this->text($child['displayUrl'] ?? null);
                    $childVideoSource = $this->text($child['videoUrl'] ?? null);
                    $importedCover = $childDisplay !== '' ? ($this->cover($childDisplay, $url)['urls'][0] ?? null) : null;

                    if ($childVideoSource !== '') {
                        $importedVideo = $this->video($childVideoSource, $url, 'http');

                        if ($importedVideo !== null) {
                            $mediaItems[] = [
                                'type' => 'video',
                                'url' => $importedVideo,
                                'cover_url' => $importedCover,
                            ];

                            if ($importedCover !== null) {
                                $childUrls[] = $importedCover;
                            }

                            continue;
                        }
                    }

                    if ($importedCover !== null) {
                        $childUrls[] = $importedCover;
                        $mediaItems[] = [
                            'type' => 'image',
                            'url' => $importedCover,
                            'cover_url' => null,
                        ];
                    }
                }

                if ($childUrls !== []) {
                    $cover['urls'] = $childUrls;
                }
            }
        }

        $firstChild = is_array($item['childPosts'][0] ?? null) ? $item['childPosts'][0] : [];
        $aspect = self::classifyAspect(
            $cover['width'] ?? $this->positiveInt($item['dimensionsWidth'] ?? $firstChild['dimensionsWidth'] ?? null),
            $cover['height'] ?? $this->positiveInt($item['dimensionsHeight'] ?? $firstChild['dimensionsHeight'] ?? null),
        );

        return new ScrapedPostData(
            platform: 'instagram',
            url: 'https://www.instagram.com/'.(str_contains($url, '/reel/') ? 'reel' : (str_contains($url, '/tv/') ? 'tv' : 'p')).'/'.$shortCode.'/',
            urlHash: $this->urlHashFor($url),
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
            videoUrl: $videoUrl,
            pendingCoverUrl: $pendingCoverUrl,
            pendingVideoUrl: $pendingVideoUrl,
            pendingVideoImportMode: $pendingVideoMode,
            mediaItems: $mediaItems,
        );
    }

    private function fromOEmbed(string $url, string $platform, bool $deferMedia): ScrapedPostData
    {
        $endpoint = match ($platform) {
            'tiktok' => 'https://www.tiktok.com/oembed?url=',
            'x' => 'https://publish.twitter.com/oembed?url=',
            'youtube' => 'https://www.youtube.com/oembed?url=',
            'vimeo' => 'https://vimeo.com/api/oembed.json?url=',
            default => throw new RuntimeException('No oEmbed endpoint for this platform.'),
        };

        $response = $this->guard->getFollowingSafeRedirects($endpoint.rawurlencode($url), 5, 3, [
            'User-Agent' => HttpUserAgent::SENTIMENT_SCRAPER,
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
        $isVideo = $platform !== 'x' && $platform !== 'youtube';
        $videoUrl = null;

        if ($deferMedia) {
            $cover = ['urls' => $thumbnail !== '' ? [$thumbnail] : [], 'width' => null, 'height' => null];
            $pendingCoverUrl = $thumbnail !== '' ? $thumbnail : null;
            $pendingVideoUrl = $isVideo ? $url : null;
            $pendingVideoMode = $isVideo ? 'yt-dlp' : null;
        } else {
            $cover = $thumbnail === '' ? ['urls' => [], 'width' => null, 'height' => null] : $this->cover($thumbnail, $url);

            if ($platform !== 'youtube' && ($isVideo || $platform === 'x') && $this->ytDlp->supports($url)) {
                $videoUrl = $this->video($url, $url, 'yt-dlp');
            }

            $pendingCoverUrl = null;
            $pendingVideoUrl = null;
            $pendingVideoMode = null;
        }

        $aspect = self::classifyAspect(
            $cover['width'] ?? $this->positiveInt($data['thumbnail_width'] ?? $data['width'] ?? null),
            $cover['height'] ?? $this->positiveInt($data['thumbnail_height'] ?? $data['height'] ?? null),
        );

        return new ScrapedPostData(
            platform: $platform,
            url: $url,
            urlHash: $this->urlHashFor($url),
            shortCode: substr($this->urlHashFor($url), 0, 16),
            author: $this->text($data['author_name'] ?? null),
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: 0,
            comments: 0,
            type: $videoUrl !== null || $isVideo ? 'Video' : 'Image',
            slideCount: 1,
            imageUrls: $cover['urls'],
            publishedAt: null,
            aspect: $aspect,
            videoUrl: $videoUrl,
            pendingCoverUrl: $pendingCoverUrl,
            pendingVideoUrl: $pendingVideoUrl,
            pendingVideoImportMode: $pendingVideoMode,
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

    private function fromYtDlp(string $url, bool $deferMedia): ScrapedPostData
    {
        $result = Process::timeout((int) config('services.yt_dlp.inspect_timeout', 15))->run([
            (string) config('services.yt_dlp.path', 'yt-dlp'),
            '--dump-single-json',
            '--no-download',
            '--no-playlist',
            '--ignore-config',
            '--no-warnings',
            '--no-check-formats',
            '--extractor-retries',
            '1',
            '--retries',
            '1',
            '--socket-timeout',
            '8',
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

        if ($deferMedia) {
            $cover = ['urls' => $thumbnail !== '' ? [$thumbnail] : [], 'width' => null, 'height' => null];
            $videoUrl = null;
            $pendingCoverUrl = $thumbnail !== '' ? $thumbnail : null;
            $pendingVideoUrl = $type === 'Video' ? $pageUrl : null;
            $pendingVideoMode = $type === 'Video' ? 'yt-dlp' : null;
        } else {
            $cover = $this->cover($thumbnail, $pageUrl);
            $videoUrl = $type === 'Video' ? $this->video($pageUrl, $pageUrl, 'yt-dlp') : null;
            $pendingCoverUrl = null;
            $pendingVideoUrl = null;
            $pendingVideoMode = null;
        }

        $aspect = self::classifyAspect(
            $cover['width'] ?? $this->positiveInt($entry['width'] ?? null),
            $cover['height'] ?? $this->positiveInt($entry['height'] ?? null),
            is_numeric($entry['aspect_ratio'] ?? null) ? (float) $entry['aspect_ratio'] : null,
        );

        return new ScrapedPostData(
            platform: $this->platform($url),
            url: $pageUrl,
            urlHash: $this->urlHashFor($pageUrl),
            shortCode: $this->text($entry['id'] ?? $entry['display_id'] ?? null) ?: substr($this->urlHashFor($pageUrl), 0, 16),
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
            videoUrl: $videoUrl,
            pendingCoverUrl: $pendingCoverUrl,
            pendingVideoUrl: $pendingVideoUrl,
            pendingVideoImportMode: $pendingVideoMode,
        );
    }

    private function fromHtml(string $url, bool $deferMedia): ScrapedPostData
    {
        try {
            $response = $this->guard->getFollowingSafeRedirects($url, 10, 5, [
                'User-Agent' => HttpUserAgent::BROWSER,
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
            ]);
        } catch (Throwable $exception) {
            $fallback = $this->tryFromKeenable($url, $deferMedia);

            if ($fallback !== null) {
                return $fallback;
            }

            throw $exception;
        }

        if (! $response->successful()) {
            $fallback = $this->tryFromKeenable($url, $deferMedia);

            if ($fallback !== null) {
                return $fallback;
            }

            if (in_array($response->status(), [403, 429, 503], true)) {
                throw ValidationException::withMessages([
                    'url' => 'This website blocks automated reading (HTTP '.$response->status().'). Use Manual entry to paste the article text and image.',
                ]);
            }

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
        $extractor = $this->htmlExtractor ?? new HtmlPostExtractor;
        $parsed = $extractor->parse($body, $finalUrl);

        if ($extractor->isAntiBotChallenge($parsed['title'], $parsed['caption'], $body)) {
            $fallback = $this->tryFromKeenable($finalUrl, $deferMedia);

            if ($fallback !== null) {
                return $fallback;
            }

            throw ValidationException::withMessages([
                'url' => 'This website blocks automated reading (anti-bot protection). Use Manual entry to paste the article text and image.',
            ]);
        }

        if ($parsed['title'] === '' && $parsed['caption'] === '') {
            $fallback = $this->tryFromKeenable($finalUrl, $deferMedia);

            if ($fallback !== null) {
                return $fallback;
            }

            throw ValidationException::withMessages([
                'url' => 'The link contains no readable caption or text to analyze.',
            ]);
        }

        $platform = $this->platform($finalUrl);
        $resolver = $this->mediaResolver ?? app(NewsMediaResolver::class);
        $candidateImages = $resolver->resolveForArticle($finalUrl, $body, allowKeenableFallback: false);

        if ($parsed['image'] !== null) {
            $upscaledMeta = $resolver->upscaleUrl($parsed['image']);

            if (! in_array($upscaledMeta, $candidateImages, true)) {
                $candidateImages[] = $upscaledMeta;
            }
        }

        $candidateImages = array_slice($candidateImages, 0, 5);
        $imageUrls = [];
        $mediaItems = [];
        $coverWidth = null;
        $coverHeight = null;
        $pendingCoverUrl = null;

        if ($deferMedia) {
            $imageUrls = $candidateImages;
            $pendingCoverUrl = $candidateImages[0] ?? null;
        } else {
            foreach ($candidateImages as $index => $candidateUrl) {
                $imported = $this->cover($candidateUrl, $finalUrl);

                if ($imported['urls'] === []) {
                    continue;
                }

                $storedUrl = $imported['urls'][0];
                $imageUrls[] = $storedUrl;
                $mediaItems[] = ['type' => 'image', 'url' => $storedUrl, 'cover_url' => null];

                if ($index === 0) {
                    $coverWidth = $imported['width'];
                    $coverHeight = $imported['height'];
                }
            }
        }

        $aspect = self::classifyAspect(
            $coverWidth ?? $parsed['image_width'],
            $coverHeight ?? $parsed['image_height'],
        );
        $caption = $parsed['caption'];

        if ($extractor->isShellOnly($caption, $finalUrl, $imageUrls)) {
            $fallback = $this->tryFromKeenable($finalUrl, $deferMedia);

            if ($fallback !== null) {
                return $fallback;
            }

            throw ValidationException::withMessages([
                'url' => 'The post could not be read. It may be private or require a login.',
            ]);
        }

        return new ScrapedPostData(
            platform: $platform,
            url: $finalUrl,
            urlHash: $this->urlHashFor($finalUrl),
            shortCode: substr($this->urlHashFor($finalUrl), 0, 16),
            author: $parsed['site'],
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: 0,
            comments: 0,
            type: 'Article',
            slideCount: max(1, count($imageUrls)),
            imageUrls: $imageUrls,
            publishedAt: $this->timestamp($parsed['published_time']),
            aspect: $aspect,
            pendingCoverUrl: $pendingCoverUrl,
            mediaItems: $mediaItems,
        );
    }

    /**
     * Fallback article/page reader using Keenable `POST /v1/fetch` when direct HTTP is blocked
     * (403, 429, 503, Cloudflare anti-bot challenge, or JS-only shell).
     */
    private function tryFromKeenable(string $url, bool $deferMedia): ?ScrapedPostData
    {
        $client = $this->keenable ?? app(KeenableClient::class);

        if (! $client->isConfigured()) {
            return null;
        }

        try {
            $results = $client->fetchBatch([$url], maxChars: 6000, images: 10, maxAgeHours: 0.0);
        } catch (Throwable) {
            return null;
        }

        $entry = $results[$url] ?? (count($results) > 0 ? array_values($results)[0] : null);

        if (! is_array($entry)) {
            return null;
        }

        $finalUrl = is_string($entry['url'] ?? null) && trim($entry['url']) !== '' ? trim($entry['url']) : $url;
        $title = trim((string) ($entry['title'] ?? ''));
        $rawContent = trim((string) ($entry['content'] ?? ''));
        $cleanContent = trim((string) preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $rawContent));
        $cleanContent = trim((string) preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $cleanContent));
        $cleanContent = trim((string) preg_replace('/^#{1,6}\s*/m', '', $cleanContent));
        $cleanContent = str_replace(['**', '__'], '', $cleanContent);

        $captionParts = array_filter([
            $title,
            mb_substr($cleanContent, 0, 2500),
        ], static fn (string $part): bool => $part !== '');

        $caption = trim(implode("\n\n", $captionParts));

        if ($caption === '') {
            return null;
        }

        $resolver = $this->mediaResolver ?? app(NewsMediaResolver::class);
        $candidateImages = $resolver->extractImagesFromKeenableEntry($entry, $finalUrl);
        $imageUrls = [];
        $mediaItems = [];
        $coverWidth = null;
        $coverHeight = null;
        $pendingCoverUrl = null;

        if ($deferMedia) {
            $imageUrls = $candidateImages;
            $pendingCoverUrl = $candidateImages[0] ?? null;
        } else {
            foreach ($candidateImages as $index => $candidateUrl) {
                $imported = $this->cover($candidateUrl, $finalUrl);

                if ($imported['urls'] === []) {
                    continue;
                }

                $storedUrl = $imported['urls'][0];
                $imageUrls[] = $storedUrl;
                $mediaItems[] = ['type' => 'image', 'url' => $storedUrl, 'cover_url' => null];

                if ($index === 0) {
                    $coverWidth = $imported['width'];
                    $coverHeight = $imported['height'];
                }
            }
        }

        $author = trim((string) ($entry['author'] ?? ''));

        if ($author === '') {
            $host = strtolower((string) parse_url($finalUrl, PHP_URL_HOST));
            $author = ucfirst(preg_replace('/^www\./', '', $host) ?? $host);
        }

        return new ScrapedPostData(
            platform: $this->platform($finalUrl),
            url: $finalUrl,
            urlHash: $this->urlHashFor($finalUrl),
            shortCode: substr($this->urlHashFor($finalUrl), 0, 16),
            author: $author,
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: 0,
            comments: 0,
            type: 'Article',
            slideCount: max(1, count($imageUrls)),
            imageUrls: $imageUrls,
            publishedAt: $this->timestamp(is_string($entry['published_at'] ?? null) ? $entry['published_at'] : null),
            aspect: self::classifyAspect($coverWidth, $coverHeight),
            pendingCoverUrl: $pendingCoverUrl,
            mediaItems: $mediaItems,
        );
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
     * Best-effort local copy of a scraped video so the detail preview can play without expired
     * signed CDN links or CORS blocks. A failed or oversized download falls back to the cover.
     */
    private function video(?string $url, string $sourceUrl, string $importMode): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        try {
            $imported = $this->importer->import($url, $sourceUrl, 'video', $importMode);
            $stored = $imported['public_url'] ?: $imported['url'];

            return is_string($stored) && $stored !== '' ? $stored : null;
        } catch (Throwable) {
            return null;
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
