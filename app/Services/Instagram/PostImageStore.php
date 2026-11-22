<?php

namespace App\Services\Instagram;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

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

    private const POOL_CONCURRENCY = 5;

    private const HEADERS = [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        'Accept' => 'image/jpeg,image/png,image/webp,*/*;q=0.8',
        'Referer' => 'https://www.instagram.com/',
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
                static fn (array $job) => $pool->as($job['key'])->withHeaders(self::HEADERS)->timeout(20)->get($job['url']),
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

        // Retry failed primary URLs once, then try fallback URLs for any post still missing a cover.
        foreach ($validByPost as $index => $httpsUrls) {
            if (count($stored[$index]) >= self::MAX_IMAGES) {
                continue;
            }

            $savedUrl = null;
            foreach ($httpsUrls as $url) {
                $savedUrl = $this->fetchAndStore($url, $disk);

                if ($savedUrl !== null) {
                    $stored[$index][] = $savedUrl;
                    break;
                }
            }

            if ($savedUrl === null) {
                Log::warning('Instagram reference image download failed after fallbacks.', [
                    'post_index' => $index,
                    'candidates' => count($httpsUrls),
                ]);
            }
        }

        return $stored;
    }

    private function fetchAndStore(string $url, string $disk): ?string
    {
        try {
            $response = Http::withHeaders(self::HEADERS)
                ->timeout(20)
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        return $this->storeResponse($response, $disk);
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

        $size = @getimagesizefromstring($body);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        $path = 'media/instagram/'.Str::ulid().'.jpg';

        if (! Storage::disk($disk)->put($path, $body, ['visibility' => 'public'])) {
            return null;
        }

        $storedUrl = Storage::disk($disk)->url($path);

        return is_string($storedUrl) && $storedUrl !== '' ? $storedUrl : null;
    }
}
