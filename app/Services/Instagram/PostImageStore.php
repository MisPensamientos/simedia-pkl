<?php

namespace App\Services\Instagram;

use Illuminate\Support\Facades\Http;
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
    private const MAX_IMAGES = 5;

    private const MAX_BYTES = 10_485_760;

    /**
     * @param  array<int, mixed>  $urls
     * @return list<string>
     */
    public function download(array $urls): array
    {
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $stored = [];

        foreach (array_slice(array_values($urls), 0, self::MAX_IMAGES) as $url) {
            if (! is_string($url) || ! str_starts_with($url, 'https://')) {
                continue;
            }

            $bytes = $this->fetch($url);

            if ($bytes === null) {
                continue;
            }

            $path = 'media/instagram/'.Str::ulid().'.jpg';

            if (! Storage::disk($disk)->put($path, $bytes, ['visibility' => 'public'])) {
                continue;
            }

            $storedUrl = Storage::disk($disk)->url($path);

            if (is_string($storedUrl) && $storedUrl !== '') {
                $stored[] = $storedUrl;
            }
        }

        return $stored;
    }

    /**
     * The image bytes, or null when the URL answers with anything else.
     */
    private function fetch(string $url): ?string
    {
        try {
            $response = Http::timeout(20)->get($url);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();

        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $size = @getimagesizefromstring($body);

        return $size !== false && $size[0] > 0 && $size[1] > 0 ? $body : null;
    }
}
