<?php

namespace App\Services\Instagram;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Copies a Reel video onto this app's media disk.
 *
 * Instagram's CDN URL is signed and expires; keeping it in `instagram_posts` produces a dead player
 * after a few days. The video is downloaded once at refresh time and the local URL is stored in its
 * place. A failed or oversized download returns null; the caller must not persist a broken Reels row.
 */
class PostVideoStore
{
    private const MAX_BYTES = 104_857_600;

    private const TIMEOUT_SECONDS = 120;

    private const CONCURRENCY = 3;

    /**
     * Download several videos, keyed by the caller's post index.
     *
     * @param  array<int, string>  $urls
     * @return array<int, string> stored URLs, only for successful downloads
     */
    public function downloadMany(array $urls): array
    {
        $jobs = [];

        foreach ($urls as $index => $url) {
            if (is_string($url) && str_starts_with($url, 'https://')) {
                $jobs[$index] = $url;
            }
        }

        if ($jobs === []) {
            return [];
        }

        $responses = Http::pool(
            static fn (Pool $pool): array => array_map(
                static fn (string $url, int $index) => $pool->as((string) $index)->timeout(self::TIMEOUT_SECONDS)->get($url),
                $jobs,
                array_keys($jobs),
            ),
            self::CONCURRENCY,
        );

        $stored = [];
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';

        foreach ($jobs as $index => $url) {
            $response = $responses[(string) $index] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $type = strtolower((string) $response->header('Content-Type'));
            $body = $response->body();

            if (! str_starts_with($type, 'video/') || $body === '' || strlen($body) > self::MAX_BYTES) {
                continue;
            }

            $extension = str_contains($type, 'quicktime') ? 'mov' : 'mp4';
            $path = 'media/instagram/reels/'.Str::ulid().'.'.$extension;

            if (! Storage::disk($disk)->put($path, $body, ['visibility' => 'public'])) {
                continue;
            }

            $storedUrl = Storage::disk($disk)->url($path);

            if (is_string($storedUrl) && $storedUrl !== '') {
                $stored[$index] = $storedUrl;
            }
        }

        return $stored;
    }
}
