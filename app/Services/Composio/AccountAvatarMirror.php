<?php

namespace App\Services\Composio;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mirrors external Instagram profile pictures onto local public storage so the UI never depends
 * on time-limited signed CDN URLs (`scontent-*.cdninstagram.com`) that expire with HTTP 403.
 */
class AccountAvatarMirror
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const TIMEOUT_SECONDS = 8;

    /**
     * Whether the URL points to an ephemeral Meta/Instagram CDN whose signatures expire.
     */
    public static function isEphemeralCdnUrl(?string $url): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '') {
            return false;
        }

        return str_ends_with($host, 'cdninstagram.com') || str_ends_with($host, 'fbcdn.net');
    }

    /**
     * Download an external avatar into `public` storage and return its `/storage/avatars/...` path.
     *
     * Returns `null` when an ephemeral CDN URL cannot be downloaded, ensuring expired signed URLs
     * are never persisted to the database.
     */
    public function mirror(?string $url): ?string
    {
        $trimmed = $url !== null ? trim($url) : '';

        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '/storage/')) {
            return $trimmed;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)->get($trimmed);

            if (! $response->successful()) {
                return self::isEphemeralCdnUrl($trimmed) ? null : $trimmed;
            }

            $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $body = $response->body();

            if (! str_starts_with($contentType, 'image/') || $body === '' || strlen($body) > self::MAX_BYTES) {
                return self::isEphemeralCdnUrl($trimmed) ? null : $trimmed;
            }

            $extension = match ($contentType) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => 'jpg',
            };

            $path = 'avatars/'.strtolower((string) Str::ulid()).'.'.$extension;
            Storage::disk('public')->put($path, $body);

            return '/storage/'.$path;
        } catch (Throwable) {
            return self::isEphemeralCdnUrl($trimmed) ? null : $trimmed;
        }
    }
}
