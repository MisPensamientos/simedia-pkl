<?php

namespace App\Services\Media;

use Illuminate\Http\Client\Response;

/**
 * Probes a URL that may already point at an image or video file.
 *
 * A HEAD request is enough for the common case. Some servers reject HEAD with 405; those get one
 * ranged GET so the selector still works without downloading the whole file.
 */
final class DirectMediaExtractor
{
    private const IMAGE_MAX_BYTES = 10 * 1024 * 1024;

    private const VIDEO_MAX_BYTES = 300 * 1024 * 1024;

    public function __construct(private readonly UrlSafetyGuard $guard) {}

    public function tryExtract(string $url): ?ScrapedMediaItem
    {
        $response = $this->guard->headFollowingSafeRedirects($url);

        if (in_array($response->status(), [405, 501], true)) {
            $response = $this->guard->getFollowingSafeRedirects(
                $url,
                10,
                5,
                ['Range' => 'bytes=0-1024'],
            );
        }

        if (! $response->successful()) {
            return null;
        }

        $type = $this->contentType($response);
        $kind = match (true) {
            str_starts_with($type, 'image/') => 'image',
            str_starts_with($type, 'video/') => 'video',
            default => null,
        };

        if ($kind === null) {
            return null;
        }

        $size = $this->contentLength($response);
        $limit = $kind === 'image' ? self::IMAGE_MAX_BYTES : self::VIDEO_MAX_BYTES;
        $tooLarge = $size !== null && $size > $limit;

        return new ScrapedMediaItem(
            kind: $kind,
            url: $url,
            import_mode: 'http',
            preview_url: $url,
            size_bytes: $size,
            too_large: $tooLarge,
            reason: $tooLarge
                ? ($kind === 'image' ? 'The image is larger than 10 MB.' : 'The video is larger than 300 MB.')
                : null,
        );
    }

    private function contentType(Response $response): string
    {
        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        return $type;
    }

    private function contentLength(Response $response): ?int
    {
        $value = $response->header('Content-Length');

        return is_numeric($value) ? (int) $value : null;
    }
}
