<?php

namespace App\Services\ImageGeneration;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores a finished image and returns the URL the browser will load.
 *
 * Files live on the configured media disk under `media/generated/`, which is the same prefix the
 * media upload endpoint uses. The URL is built from the disk, so a deployment that moves its public
 * base only changes configuration.
 */
final class GeneratedImageStore
{
    /**
     * @return array{path: string, url: string, bytes: int}
     */
    public function storeJpeg(string $contents): array
    {
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';

        $path = 'media/generated/'.Str::ulid().'.jpg';

        if (! Storage::disk($disk)->put($path, $contents, ['visibility' => 'public'])) {
            throw new RuntimeException('The image could not be stored.');
        }

        $url = Storage::disk($disk)->url($path);

        if (! is_string($url) || $url === '') {
            throw new RuntimeException('The image URL could not be built.');
        }

        return [
            'path' => $path,
            'url' => $url,
            'bytes' => strlen($contents),
        ];
    }
}
