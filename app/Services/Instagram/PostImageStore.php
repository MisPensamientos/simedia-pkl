<?php

namespace App\Services\Instagram;

use App\Support\HttpUserAgent;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Copies a post's pictures onto the media disk.
 *
 * Instagram's CDN URLs expire, and the save payload only accepts public `https://`, so a reference
 * picture is re-hosted the moment it is scraped. A picture that cannot be fetched is skipped rather
 * than failing the post: a reference without images is still a usable headline and caption.
 */
class PostImageStore
{
    private const MAX_IMAGES = 1;

    private const MAX_BYTES = 10_485_760;

    private const POOL_CONCURRENCY = 10;

    private const TIMEOUT_SECONDS = 8;

    private const HEADERS = [
        'User-Agent' => HttpUserAgent::BROWSER,
        'Accept' => 'image/jpeg,image/png,image/webp,*/*;q=0.8',
        'Referer' => 'https://www.instagram.com/',
    ];

    private const FALLBACK_HEADERS = [
        'User-Agent' => HttpUserAgent::BROWSER,
        'Accept' => 'image/avif,image/webp,image/jpeg,image/png,*/*;q=0.8',
    ];

    /**
     * @param  array<int, mixed>  $urls
     * @return list<string>
     */
    public function download(array $urls): array
    {
        return $this->downloadMany([$urls])[0] ?? [];
    }

    /**
     * Download several posts' cover pictures in one concurrent pool, with retry and fallback URLs
     * when the primary Instagram CDN URL returns an error or times out.
     *
     * @param  array<int, array<int, mixed>>  $lists
     * @return array<int, list<string>> keyed by the same post indexes as `$lists`
     */
    public function downloadMany(array $lists): array
    {
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $stored = array_fill_keys(array_keys($lists), []);

        $validByPost = [];
        $primaryJobs = [];

        foreach ($lists as $index => $urls) {
            $httpsUrls = array_values(array_filter(
                array_values($urls),
                static fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://'),
            ));

            if ($httpsUrls === []) {
                continue;
            }

            $validByPost[$index] = $httpsUrls;

            foreach (array_slice($httpsUrls, 0, self::MAX_IMAGES) as $position => $url) {
                $primaryJobs[] = ['post' => $index, 'key' => $index.':'.$position, 'url' => $url];
            }
        }

        if ($primaryJobs === []) {
            return $stored;
        }

        $responses = Http::pool(
            static fn (Pool $pool): array => array_map(
                static fn (array $job) => $pool->as($job['key'])->withHeaders(self::HEADERS)->timeout(self::TIMEOUT_SECONDS)->get($job['url']),
                $primaryJobs,
            ),
            self::POOL_CONCURRENCY,
        );

        foreach ($primaryJobs as $job) {
            $savedUrl = $this->storeResponse($responses[$job['key']] ?? null, $disk);

            if ($savedUrl !== null) {
                $stored[$job['post']][] = $savedUrl;
            }
        }

        // One concurrent fallback pass for posts whose primary cover failed, trying the next
        // candidate URL when available (or retrying the primary once with alternate headers).
        $fallbackJobs = [];

        foreach ($validByPost as $index => $httpsUrls) {
            if (count($stored[$index]) >= self::MAX_IMAGES) {
                continue;
            }

            $fallbackUrl = $httpsUrls[1] ?? $httpsUrls[0] ?? null;

            if ($fallbackUrl !== null) {
                $fallbackJobs[] = ['post' => $index, 'key' => 'fb:'.$index, 'url' => $fallbackUrl];
            }
        }

        if ($fallbackJobs !== []) {
            $fallbackResponses = Http::pool(
                static fn (Pool $pool): array => array_map(
                    static fn (array $job) => $pool->as($job['key'])->withHeaders(self::FALLBACK_HEADERS)->timeout(self::TIMEOUT_SECONDS)->get($job['url']),
                    $fallbackJobs,
                ),
                self::POOL_CONCURRENCY,
            );

            foreach ($fallbackJobs as $job) {
                $savedUrl = $this->storeResponse($fallbackResponses[$job['key']] ?? null, $disk);

                if ($savedUrl !== null) {
                    $stored[$job['post']][] = $savedUrl;
                } else {
                    Log::warning('Instagram reference image download failed after fallback.', [
                        'post_index' => $job['post'],
                        'candidates' => count($validByPost[$job['post']] ?? []),
                    ]);
                }
            }
        }

        return $stored;
    }

    private function storeResponse(mixed $response, string $disk): ?string
    {
        if (! $response instanceof Response || ! $response->successful()) {
            return null;
        }

        $body = $response->body();

        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $extension = $this->imageExtension($body);

        if ($extension === null) {
            return null;
        }

        $path = 'media/instagram/'.Str::ulid().'.'.$extension;

        if (! Storage::disk($disk)->put($path, $body, ['visibility' => 'public'])) {
            return null;
        }

        $storedUrl = Storage::disk($disk)->url($path);

        return is_string($storedUrl) && $storedUrl !== '' ? $storedUrl : null;
    }

    private function imageExtension(string $body): ?string
    {
        $mime = null;

        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->buffer($body);
            if (is_string($detected)) {
                $mime = strtolower($detected);
            }
        }

        $map = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
        ];

        if ($mime !== null && isset($map[$mime])) {
            return $map[$mime];
        }

        $size = @getimagesizefromstring($body);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        $fallbackMime = strtolower((string) ($size['mime'] ?? ''));

        return $map[$fallbackMime] ?? 'jpg';
    }
}
