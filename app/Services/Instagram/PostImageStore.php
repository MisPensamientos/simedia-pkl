<?php

namespace App\Services\Instagram;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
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

    /**
     * @param  array<int, mixed>  $urls
     * @return list<string>
     */
    public function download(array $urls): array
    {
        return $this->downloadMany([$urls])[0] ?? [];
    }

    /**
     * Download several posts' pictures in one concurrent pool, keeping each post's own list.
     *
     * Each post contributes at most five pictures, and the pool runs ten requests at a time: a
     * refresh used to fetch up to fifty pictures one after another, which is what pushed the web
     * request past its 30-second limit.
     *
     * @param  array<int, array<int, mixed>>  $lists
     * @return array<int, list<string>> keyed by the same post indexes as `$lists`
     */
    public function downloadMany(array $lists): array
    {
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $stored = array_fill_keys(array_keys($lists), []);

        $jobs = [];

        foreach ($lists as $index => $urls) {
            foreach (array_slice(array_values($urls), 0, self::MAX_IMAGES) as $position => $url) {
                if (! is_string($url) || ! str_starts_with($url, 'https://')) {
                    continue;
                }

                $jobs[] = ['post' => $index, 'key' => $index.':'.$position, 'url' => $url];
            }
        }

        if ($jobs === []) {
            return $stored;
        }

        $responses = Http::pool(
            static fn (Pool $pool): array => array_map(
                static fn (array $job) => $pool->as($job['key'])->timeout(20)->get($job['url']),
                $jobs,
            ),
            10,
        );

        foreach ($jobs as $job) {
            $response = $responses[$job['key']] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $body = $response->body();

            if ($body === '' || strlen($body) > self::MAX_BYTES) {
                continue;
            }

            $size = @getimagesizefromstring($body);

            if ($size === false || $size[0] < 1 || $size[1] < 1) {
                continue;
            }

            $path = 'media/instagram/'.Str::ulid().'.jpg';

            if (! Storage::disk($disk)->put($path, $body, ['visibility' => 'public'])) {
                continue;
            }

            $storedUrl = Storage::disk($disk)->url($path);

            if (is_string($storedUrl) && $storedUrl !== '') {
                $stored[$job['post']][] = $storedUrl;
            }
        }

        return $stored;
    }
}
