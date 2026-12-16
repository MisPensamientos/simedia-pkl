<?php

namespace App\Services\ImageGeneration;

use App\Contracts\ImageGeneration\GeneratedImage;
use App\Exceptions\ImageProviderRateLimitedException;
use App\Exceptions\ImageProviderUnavailableException;
use App\Services\Media\NewsMediaResolver;
use App\Services\Media\UrlSafetyGuard;
use App\Services\Search\KeenableClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Fetches context-matched real photographs from Google Images via Serper.dev (`/images`).
 *
 * Uses a fast hybrid pipeline:
 * 1. Query negative terms + domain/keyword/aspect filtering before downloading (0 tokens).
 * 2. URL/CDN filename normalization + 64-bit perceptual dHash deduplication (0 tokens).
 * 3. Single 9router Vision multimodal call over up to 3 candidates + used slide thumbnails to
 *    reject data/chart/text-heavy images and semantic duplicates, with soft fallback on outage.
 */
final class GoogleImageScraper
{
    private const MAX_BYTES = 12_582_912;

    private const MAX_PIXELS = 12_000_000;

    private const MAX_SIDE = 4000;

    private const MIN_LONG_SIDE = 640;

    private const MIN_SHORT_SIDE = 480;

    private const FALLBACK_MIN_LONG_SIDE = 480;

    private const FALLBACK_MIN_SHORT_SIDE = 360;

    private const VISION_WAVE_SIZE = 3;

    private const MAX_VISION_WAVES = 2;

    private const NEGATIVE_QUERY_TERMS = '-infografis -grafik -epaper -watermark -site:facebook.com -site:instagram.com';

    /** @var list<string> */
    private const BLOCKED_DOMAINS = [
        // Stock photo / watermarked libraries
        'shutterstock.com',
        'istockphoto.com',
        'gettyimages.com',
        'alamy.com',
        '123rf.com',
        'dreamstime.com',
        'vecteezy.com',
        'depositphotos.com',
        'freepik.com',
        'stock.adobe.com',
        'bigstockphoto.com',
        'canstockphoto.com',
        'pond5.com',
        'envato.com',
        'pngtree.com',
        'lovepik.com',
        'pikbest.com',
        // Blocked social lookaside links
        'lookaside.fbsbx.com',
        'lookaside.instagram.com',
        // Infographic / chart / slide / document / e-paper portals
        'databoks.katadata.co.id',
        'goodstats.id',
        'statista.com',
        'slideshare.net',
        'scribd.com',
        'canva.com',
        'infogram.com',
        'piktochart.com',
        'visualcapitalist.com',
        'issuu.com',
        'yumpu.com',
        'calameo.com',
        'anyflip.com',
        'fliphtml5.com',
        'docplayer.info',
        'academia.edu',
        'researchgate.net',
        // Low-res / subtitled / pillarboxed video thumbnails
        'i.ytimg.com',
        'img.youtube.com',
        'i9.ytimg.com',
        'tiktokcdn.com',
        'tiktokcdn-us.com',
    ];

    /** @var list<string> */
    private const DATA_TEXT_KEYWORDS = [
        'infografis', 'infographic', 'grafik', 'chart', 'diagram', 'tabel', 'statistik',
        'poster', 'flyer', 'brosur', 'pamflet', 'screenshot', 'tangkapan-layar',
        'quotes', 'kutipan', 'pengumuman', 'surat-edaran', 'pricelist', 'daftar-harga',
        'epaper', 'e-paper', 'koran', 'majalah', 'kliping', 'clipping', 'kolase', 'collage',
        'pdf', 'dokumen', 'hqdefault', 'mqdefault', 'sddefault', 'shorts',
        'watermark', 'stock-photo', 'royalty-free',
    ];

    /** @var list<string> */
    private const GENERIC_FILENAMES = [
        'image', 'img', 'photo', 'picture', 'cover', 'thumb', 'thumbnail',
        'default', 'index', 'banner', 'header', 'article', 'news', 'media',
    ];

    public function __construct(
        private readonly ?UrlSafetyGuard $guard = null,
        private readonly ?GoogleImageVisionSelector $visionSelector = null,
        private readonly ?KeenableClient $keenable = null,
        private readonly ?NewsMediaResolver $mediaResolver = null,
    ) {}

    public function isConfigured(): bool
    {
        return $this->activeImageProvider() !== null;
    }

    private function activeImageProvider(): ?string
    {
        $configured = strtolower(trim((string) config('services.search.provider', 'auto')));
        $serperKey = config('services.serper.api_key');
        $serperReady = is_string($serperKey) && trim($serperKey) !== '';
        $keenableReady = ($this->keenable ?? app(KeenableClient::class))->isConfigured();

        return match ($configured) {
            'keenable' => $keenableReady ? 'keenable' : ($serperReady ? 'serper' : null),
            'serper' => $serperReady ? 'serper' : null,
            default => $serperReady ? 'serper' : ($keenableReady ? 'keenable' : null),
        };
    }

    /**
     * Records existing slide media (such as Slide 1's reference cover) into the deduplication lists
     * and vision thumbnail pool so later slides never scrape the same photo again.
     *
     * @param  array<int, mixed>  $mediaUrls
     * @param  list<string>  $usedUrls
     * @param  list<array{full: string, inner: string}>  $usedHashes
     * @param  list<string>  $usedThumbnails
     */
    public function seedExistingMedia(
        array $mediaUrls,
        array &$usedUrls,
        array &$usedHashes,
        array &$usedThumbnails = [],
    ): void {
        $guard = $this->guard ?? new UrlSafetyGuard;
        $vision = $this->visionSelector ?? new GoogleImageVisionSelector;
        $maxBytes = (int) config('services.image_generation.cloudflare.max_bytes', self::MAX_BYTES);
        $disk = (string) config('filesystems.media_disk', 'public');

        foreach ($mediaUrls as $rawUrl) {
            if (! is_string($rawUrl) || trim($rawUrl) === '') {
                continue;
            }

            $url = trim($rawUrl);
            $usedUrls[] = $url;

            try {
                $bytes = null;

                if (str_starts_with($url, '/storage/')) {
                    $relative = ltrim(substr($url, strlen('/storage/')), '/');
                    if ($relative !== '' && Storage::disk($disk)->exists($relative)) {
                        $bytes = Storage::disk($disk)->get($relative);
                    }
                } elseif (preg_match('#^https?://#i', $url) === 1) {
                    $bytes = $this->download($guard, $url, $maxBytes);
                }

                if (is_string($bytes) && $bytes !== '') {
                    $hash = ImageVisualHash::compute($bytes);
                    if ($hash !== null && ! ImageVisualHash::isDuplicate($hash, $usedHashes)) {
                        $usedHashes[] = $hash;
                    }

                    $thumb = $vision->makeThumbnailDataUri($bytes);
                    if ($thumb !== null && ! in_array($thumb, $usedThumbnails, true)) {
                        $usedThumbnails[] = $thumb;
                    }
                }
            } catch (Throwable) {
                // Keep URL-level dedupe even if the seed cover cannot be fetched for visual hashing.
            }
        }
    }

    /**
     * @param  list<string>  $usedUrls  Updated with the chosen image URL so later slides skip it.
     * @param  list<array{full: string, inner: string}>  $usedHashes  Updated with the visual dHash.
     * @param  list<string>  $usedThumbnails  Updated with the 320px JPEG data URI for Vision dedupe.
     */
    public function fetch(
        string $query,
        array &$usedUrls = [],
        array &$usedHashes = [],
        array &$usedThumbnails = [],
        ?string $context = null,
        ?string $fallbackQuery = null,
    ): GeneratedImage {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Google Image search (SERPER_API_KEY) is not configured on this server.');
        }

        $normalizedQuery = trim((string) preg_replace('/\s+/u', ' ', $query));

        if ($normalizedQuery === '') {
            throw new RuntimeException('The image search query is empty.');
        }

        $queries = [$normalizedQuery];
        $normalizedFallback = is_string($fallbackQuery) ? trim((string) preg_replace('/\s+/u', ' ', $fallbackQuery)) : '';

        if ($normalizedFallback !== '' && mb_strtolower($normalizedFallback) !== mb_strtolower($normalizedQuery)) {
            $queries[] = $normalizedFallback;
        }

        foreach ($queries as $activeQuery) {
            $candidates = $this->searchImages($activeQuery);

            foreach ([true, false] as $strictResolution) {
                $ranked = $this->rankCandidates($candidates, $usedUrls, strictResolution: $strictResolution);

                if ($ranked === []) {
                    continue;
                }

                $selected = $this->pickFromRanked(
                    $ranked,
                    $strictResolution,
                    $usedUrls,
                    $usedHashes,
                    $usedThumbnails,
                    $context ?? $activeQuery,
                );

                if ($selected instanceof GeneratedImage) {
                    return $selected;
                }
            }
        }

        throw new RuntimeException('None of the Google image candidates could be downloaded.');
    }

    /**
     * @param  list<array{url: string, area: int, hd: bool}>  $ranked
     * @param  list<string>  $usedUrls
     * @param  list<array{full: string, inner: string}>  $usedHashes
     * @param  list<string>  $usedThumbnails
     */
    private function pickFromRanked(
        array $ranked,
        bool $strictResolution,
        array &$usedUrls,
        array &$usedHashes,
        array &$usedThumbnails,
        string $context,
    ): ?GeneratedImage {
        $guard = $this->guard ?? new UrlSafetyGuard;
        $vision = $this->visionSelector ?? new GoogleImageVisionSelector;
        $useVision = $vision->isAvailable();
        $maxBytes = (int) config('services.image_generation.cloudflare.max_bytes', self::MAX_BYTES);

        $cursor = 0;
        $totalRanked = count($ranked);
        $waves = $useVision ? self::MAX_VISION_WAVES : 1;
        /** @var array{url: string, image: GeneratedImage, hash: ?array{full: string, inner: string}, thumb: ?string}|null $softFallback */
        $softFallback = null;

        for ($wave = 0; $wave < $waves && $cursor < $totalRanked; $wave++) {
            /** @var list<array{url: string, image: GeneratedImage, hash: ?array{full: string, inner: string}, thumb: ?string}> $downloaded */
            $downloaded = [];
            $targetWaveSize = $useVision ? self::VISION_WAVE_SIZE : 1;

            while ($cursor < $totalRanked && count($downloaded) < $targetWaveSize) {
                $url = $ranked[$cursor]['url'];
                $cursor++;

                try {
                    $bytes = $this->download($guard, $url, $maxBytes);
                    $image = $this->validateImage($bytes, strictResolution: $strictResolution);
                } catch (Throwable) {
                    continue;
                }

                $hash = ImageVisualHash::compute($bytes);

                if ($hash !== null && ImageVisualHash::isDuplicate($hash, $usedHashes)) {
                    $usedUrls[] = $url;

                    continue;
                }

                // Also skip visual duplicates within the same candidate wave.
                $waveHashes = array_values(array_filter(array_column($downloaded, 'hash')));
                if ($hash !== null && ImageVisualHash::isDuplicate($hash, $waveHashes)) {
                    $usedUrls[] = $url;

                    continue;
                }

                $entry = [
                    'url' => $url,
                    'image' => $image,
                    'hash' => $hash,
                    'thumb' => $useVision ? $vision->makeThumbnailDataUri($bytes) : null,
                ];
                $downloaded[] = $entry;
                $softFallback ??= $entry;
            }

            if ($downloaded === []) {
                break;
            }

            if (! $useVision) {
                return $this->commitSelection($downloaded[0], $usedUrls, $usedHashes, $usedThumbnails);
            }

            $thumbs = [];
            $thumbIndexMap = [];

            foreach ($downloaded as $idx => $entry) {
                if (is_string($entry['thumb']) && $entry['thumb'] !== '') {
                    $thumbs[] = $entry['thumb'];
                    $thumbIndexMap[] = $idx;
                }
            }

            if ($thumbs === []) {
                return $this->commitSelection($downloaded[0], $usedUrls, $usedHashes, $usedThumbnails);
            }

            $decision = $vision->select($thumbs, $usedThumbnails, $context);

            if ($decision['status'] === 'picked' && $decision['index'] !== null) {
                $chosenIdx = $thumbIndexMap[$decision['index']] ?? 0;

                return $this->commitSelection($downloaded[$chosenIdx], $usedUrls, $usedHashes, $usedThumbnails);
            }

            if ($decision['status'] === 'fallback') {
                return $this->commitSelection($downloaded[0], $usedUrls, $usedHashes, $usedThumbnails);
            }

            // Vision explicitly rejected all candidates in this wave; mark their URLs skipped before next wave.
            foreach ($downloaded as $entry) {
                $usedUrls[] = $entry['url'];
            }
        }

        if ($softFallback !== null) {
            return $this->commitSelection($softFallback, $usedUrls, $usedHashes, $usedThumbnails);
        }

        return null;
    }

    /**
     * @param  array{url: string, image: GeneratedImage, hash: ?array{full: string, inner: string}, thumb: ?string}  $selected
     * @param  list<string>  $usedUrls
     * @param  list<array{full: string, inner: string}>  $usedHashes
     * @param  list<string>  $usedThumbnails
     */
    private function commitSelection(
        array $selected,
        array &$usedUrls,
        array &$usedHashes,
        array &$usedThumbnails,
    ): GeneratedImage {
        $usedUrls[] = $selected['url'];

        if ($selected['hash'] !== null) {
            $usedHashes[] = $selected['hash'];
        }

        if (is_string($selected['thumb']) && $selected['thumb'] !== '') {
            $usedThumbnails[] = $selected['thumb'];
        }

        return $selected['image'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchImages(string $query): array
    {
        if ($this->activeImageProvider() === 'keenable') {
            return $this->searchImagesViaKeenable($query);
        }

        $searchQuery = trim($query.' '.self::NEGATIVE_QUERY_TERMS);
        $cacheKey = 'serper-google-images:v5:'.sha1(mb_strtolower($searchQuery));
        $ttlMinutes = max(1, (int) config('services.serper.cache_minutes', 60));

        /** @var list<array<string, mixed>>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $apiKey = trim((string) config('services.serper.api_key'));
        $baseUrl = rtrim((string) config('services.serper.base_url', 'https://google.serper.dev'), '/');
        $timeout = max(3, (int) config('services.serper.timeout', 15));

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => $apiKey,
                'Content-Type' => 'application/json',
            ])
                ->acceptJson()
                ->timeout($timeout)
                ->post($baseUrl.'/images', [
                    'q' => $searchQuery,
                    'gl' => (string) config('services.serper.country', 'id'),
                    'hl' => (string) config('services.serper.language', 'id'),
                    'num' => 10,
                ]);
        } catch (ConnectionException) {
            throw new ImageProviderUnavailableException('Google Image search could not be reached.');
        }

        if ($response->status() === 429) {
            throw new ImageProviderRateLimitedException('Google Image search rate limit was reached.');
        }

        if ($response->serverError()) {
            throw new ImageProviderUnavailableException('Google Image search is unavailable (HTTP '.$response->status().').');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Google Image search rejected the request (HTTP '.$response->status().').');
        }

        $images = $response->json('images');
        $items = is_array($images)
            ? array_values(array_filter($images, static fn (mixed $item): bool => is_array($item)))
            : [];

        if ($items !== []) {
            Cache::put($cacheKey, $items, now()->addMinutes($ttlMinutes));
        }

        return $items;
    }

    /**
     * Harvest real editorial photographs for a story query via Keenable search + 4-layer
     * NewsMediaResolver (WP-JSON raw featured media, HTML gallery, CDN upscaler, and Keenable
     * live fetch fallback).
     *
     * @return list<array<string, mixed>>
     */
    private function searchImagesViaKeenable(string $query): array
    {
        $normalized = trim($query);
        $cacheKey = 'keenable-news-images:v1:'.sha1(mb_strtolower($normalized));
        $ttlMinutes = max(1, (int) config('services.keenable.cache_minutes', 60));

        /** @var list<array<string, mixed>>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $client = $this->keenable ?? app(KeenableClient::class);
        $resolver = $this->mediaResolver ?? app(NewsMediaResolver::class);

        try {
            $payload = $client->search($normalized, [
                'mode' => 'pro',
                'max_results' => 8,
                'exclude_domains' => [
                    'instagram.com',
                    'tiktok.com',
                    'x.com',
                    'twitter.com',
                    'facebook.com',
                    'threads.net',
                    'youtube.com',
                    'youtu.be',
                ],
                'snippet_max_length' => 300,
            ]);
        } catch (RuntimeException $exception) {
            if (str_contains($exception->getMessage(), 'rate limit')) {
                throw new ImageProviderRateLimitedException($exception->getMessage(), previous: $exception);
            }

            throw new ImageProviderUnavailableException($exception->getMessage(), previous: $exception);
        }

        $entries = is_array($payload['results'] ?? null) ? $payload['results'] : [];
        $urls = [];
        $metaByUrl = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $url = is_string($entry['url'] ?? null) ? trim($entry['url']) : '';

            if ($url === '' || isset($metaByUrl[$url])) {
                continue;
            }

            $urls[] = $url;
            $metaByUrl[$url] = [
                'title' => trim((string) ($entry['title'] ?? '')),
                'domain' => strtolower((string) parse_url($url, PHP_URL_HOST)),
            ];
        }

        if ($urls === []) {
            return [];
        }

        $resolvedByUrl = $resolver->resolveBatch($urls);
        $items = [];
        $seenImage = [];

        foreach ($urls as $articleUrl) {
            $images = $resolvedByUrl[$articleUrl] ?? [];
            $meta = $metaByUrl[$articleUrl];

            foreach ($images as $imageUrl) {
                if (isset($seenImage[$imageUrl])) {
                    continue;
                }

                $seenImage[$imageUrl] = true;
                $items[] = [
                    'imageUrl' => $imageUrl,
                    'title' => $meta['title'],
                    'domain' => $meta['domain'],
                    'link' => $articleUrl,
                    'imageWidth' => 1200,
                    'imageHeight' => 800,
                ];
            }
        }

        if ($items !== []) {
            Cache::put($cacheKey, $items, now()->addMinutes($ttlMinutes));
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @param  list<string>  $usedUrls
     * @return list<array{url: string, area: int, hd: bool}>
     */
    private function rankCandidates(array $candidates, array $usedUrls, bool $strictResolution = true): array
    {
        $usedNormalized = [];
        $usedFilenames = [];

        foreach ($usedUrls as $usedUrl) {
            $usedNormalized[$this->normalizeUrl($usedUrl)] = true;
            $filenameKey = $this->filenameKey($usedUrl);
            if ($filenameKey !== null) {
                $usedFilenames[$filenameKey] = true;
            }
        }

        $minLong = $strictResolution ? self::MIN_LONG_SIDE : self::FALLBACK_MIN_LONG_SIDE;
        $minShort = $strictResolution ? self::MIN_SHORT_SIDE : self::FALLBACK_MIN_SHORT_SIDE;

        $seen = [];
        $ranked = [];

        foreach ($candidates as $item) {
            $url = is_string($item['imageUrl'] ?? null) ? trim($item['imageUrl']) : '';

            if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
                continue;
            }

            $normalized = $this->normalizeUrl($url);
            $filenameKey = $this->filenameKey($url);

            if (isset($usedNormalized[$normalized])
                || ($filenameKey !== null && isset($usedFilenames[$filenameKey]))
                || isset($seen[$normalized])
                || $this->isBlockedDomain($url)
                || $this->looksLikeDataOrTextGraphic($item, $url)) {
                continue;
            }

            $width = is_numeric($item['imageWidth'] ?? null) ? (int) $item['imageWidth'] : 0;
            $height = is_numeric($item['imageHeight'] ?? null) ? (int) $item['imageHeight'] : 0;

            if ($width > 0 && $height > 0) {
                if (($height / $width) > 2.2 || ($width / $height) > 2.5) {
                    continue;
                }

                if (max($width, $height) < $minLong || min($width, $height) < $minShort) {
                    continue;
                }

                if (max($width, $height) > self::MAX_SIDE || ($width * $height) > self::MAX_PIXELS) {
                    continue;
                }
            }

            $seen[$normalized] = true;

            $ranked[] = [
                'url' => $url,
                'area' => max(0, $width * $height),
                'hd' => max($width, $height) >= 1000 && min($width, $height) >= 720,
            ];
        }

        usort($ranked, static function (array $a, array $b): int {
            if ($a['hd'] !== $b['hd']) {
                return $a['hd'] ? -1 : 1;
            }

            return $b['area'] <=> $a['area'];
        });

        return $ranked;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function looksLikeDataOrTextGraphic(array $item, string $url): bool
    {
        $haystack = strtolower(implode(' ', array_filter([
            is_string($item['title'] ?? null) ? $item['title'] : '',
            is_string($item['link'] ?? null) ? $item['link'] : '',
            $url,
        ])));

        foreach (self::DATA_TEXT_KEYWORDS as $keyword) {
            if (str_contains($haystack, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeUrl(string $url): string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts)) {
            return strtolower(trim($url));
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        return $host.$path;
    }

    private function filenameKey(string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $base = strtolower(pathinfo($path, PATHINFO_FILENAME));

        if (strlen($base) < 6 || in_array($base, self::GENERIC_FILENAMES, true)) {
            return null;
        }

        return $base;
    }

    private function isBlockedDomain(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '') {
            return true;
        }

        foreach (self::BLOCKED_DOMAINS as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }

    private function download(UrlSafetyGuard $guard, string $url, int $maxBytes): string
    {
        $response = $guard->getFollowingSafeRedirects(
            $url,
            timeoutSeconds: 12,
            headers: [
                'User-Agent' => 'Mozilla/5.0 (compatible; simedia/1.0)',
                'Accept' => 'image/*,*/*;q=0.8',
            ],
        );

        if (! $response->successful()) {
            throw new RuntimeException('Image download failed (HTTP '.$response->status().').');
        }

        $bytes = $response->body();

        if ($bytes === '' || strlen($bytes) > max(1, $maxBytes)) {
            throw new RuntimeException('Downloaded image size is out of bounds.');
        }

        return $bytes;
    }

    private function validateImage(string $bytes, bool $strictResolution = true): GeneratedImage
    {
        $sizeInfo = @getimagesizefromstring($bytes);

        if (! is_array($sizeInfo) || ! isset($sizeInfo[0], $sizeInfo[1], $sizeInfo['mime'])) {
            throw new RuntimeException('Downloaded content is not a valid image.');
        }

        /** @var int $width */
        $width = $sizeInfo[0];
        /** @var int $height */
        $height = $sizeInfo[1];
        /** @var string $mime */
        $mime = $sizeInfo['mime'];

        $minLong = $strictResolution ? self::MIN_LONG_SIDE : self::FALLBACK_MIN_LONG_SIDE;
        $minShort = $strictResolution ? self::MIN_SHORT_SIDE : self::FALLBACK_MIN_SHORT_SIDE;

        if (max($width, $height) < $minLong
            || min($width, $height) < $minShort
            || max($width, $height) > self::MAX_SIDE
            || ($width * $height) > self::MAX_PIXELS
            || ! str_starts_with($mime, 'image/')) {
            throw new RuntimeException('Downloaded image dimensions are out of bounds or invalid.');
        }

        return new GeneratedImage(
            contents: $bytes,
            mime: $mime,
            width: $width,
            height: $height,
            provider: 'serper',
            model: 'google-images',
        );
    }
}
