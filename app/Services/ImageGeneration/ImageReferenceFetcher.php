<?php

namespace App\Services\ImageGeneration;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** One public source image, fetched once for a reference-conditioned generation. */
final class ImageReferenceFetcher
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    /** @var array<string, string|null> */
    private array $cache = [];

    public function bytes(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        if (array_key_exists($url, $this->cache)) {
            return $this->cache[$url];
        }

        return $this->cache[$url] = $this->fetch($url);
    }

    private function fetch(string $url): ?string
    {
        if (str_starts_with($url, '/storage/')) {
            return $this->storedBytes($url);
        }

        if (! preg_match('#^https?://#i', $url) || ! $this->isPublicHost($url)) {
            return null;
        }

        try {
            $response = Http::timeout(20)->withoutRedirecting()->get($url);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful() || ! str_starts_with(strtolower((string) $response->header('Content-Type')), 'image/')) {
            return null;
        }

        if ((int) $response->header('Content-Length') > $this->maxBytes()) {
            return null;
        }

        $bytes = $response->body();

        return $bytes !== '' && strlen($bytes) <= $this->maxBytes() ? $this->normalize($bytes) : null;
    }

    private function storedBytes(string $url): ?string
    {
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $path = ltrim(substr($url, strlen('/storage/')), '/');

        if ($path === '' || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        $bytes = Storage::disk($disk)->get($path);

        return is_string($bytes) && $bytes !== '' && strlen($bytes) <= $this->maxBytes() ? $this->normalize($bytes) : null;
    }

    private function normalize(string $bytes): ?string
    {
        $size = @getimagesizefromstring($bytes);

        if (! is_array($size) || ! isset($size[0], $size[1])) {
            return null;
        }

        [$width, $height] = $size;

        if ($width <= 512 && $height <= 512) {
            return $bytes;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $scale = 512 / max($width, $height);
        $nextWidth = max(1, (int) round($width * $scale));
        $nextHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($nextWidth, $nextHeight);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $nextWidth, $nextHeight, $white);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $nextWidth, $nextHeight, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 90);
        $normalized = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($image);

        return $normalized !== '' ? $normalized : null;
    }

    private function maxBytes(): int
    {
        return max(1, (int) config('services.image_generation.cloudflare.reference_max_bytes', self::MAX_BYTES));
    }

    private function isPublicHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : gethostbynamel($host);

        if ($addresses === false || $addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
