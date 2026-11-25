<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Reads a social post through yt-dlp without downloading it.
 *
 * The binary is addressed as an array argument, never a shell string. A missing binary, a private
 * post, and a timeout all become the same clean validation error so the caller cannot tell which
 * command ran or why it failed.
 */
final class YtDlpMediaExtractor
{
    private const VIDEO_MAX_BYTES = 300 * 1024 * 1024;

    private const SOCIAL_HOSTS = [
        'youtube.com',
        'youtu.be',
        'tiktok.com',
        'instagram.com',
        'x.com',
        'twitter.com',
        'facebook.com',
        'fb.watch',
        'threads.net',
        'vimeo.com',
    ];

    private ?string $lastSourceLabel = null;

    public function lastSourceLabel(): ?string
    {
        return $this->lastSourceLabel;
    }

    public function supports(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        foreach (self::SOCIAL_HOSTS as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<ScrapedMediaItem>
     */
    public function extract(string $url): array
    {
        $this->lastSourceLabel = null;

        try {
            $result = Process::timeout((int) config('services.yt_dlp.inspect_timeout', 25))
                ->run([
                    (string) config('services.yt_dlp.path', 'yt-dlp'),
                    '--dump-single-json',
                    '--no-download',
                    '--no-playlist',
                    '--socket-timeout',
                    '15',
                    $url,
                ]);
        } catch (Throwable) {
            throw $this->invalid();
        }

        if (! $result->successful()) {
            throw $this->invalid();
        }

        $decoded = json_decode(trim($result->output()), true);

        if (! is_array($decoded)) {
            throw $this->invalid();
        }

        $entries = isset($decoded['entries']) && is_array($decoded['entries'])
            ? $decoded['entries']
            : [$decoded];
        $this->lastSourceLabel = $this->extractSourceLabel($decoded, $entries[0] ?? null);
        $items = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $video = $this->videoItem($entry, $url);

            if ($video !== null) {
                $items[] = $video;
            }

            $thumbnail = $this->thumbnailUrl($entry);

            if ($thumbnail !== null) {
                $items[] = new ScrapedMediaItem(
                    kind: 'image',
                    url: $thumbnail,
                    import_mode: 'http',
                    preview_url: $thumbnail,
                );
            }
        }

        if ($items === []) {
            throw $this->invalid();
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $root
     */
    private function extractSourceLabel(array $root, mixed $firstEntry): ?string
    {
        $entry = is_array($firstEntry) ? $firstEntry : $root;

        foreach (['uploader_id', 'channel', 'uploader'] as $field) {
            $value = trim((string) ($entry[$field] ?? $root[$field] ?? ''));

            if ($value === '') {
                continue;
            }

            if ($field === 'uploader_id') {
                return '@'.ltrim($value, '@');
            }

            return mb_substr($value, 0, 100);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function videoItem(array $entry, string $sourceUrl): ?ScrapedMediaItem
    {
        $pageUrl = $entry['webpage_url'] ?? $entry['original_url'] ?? $sourceUrl;

        if (! is_string($pageUrl) || $pageUrl === '') {
            return null;
        }

        $duration = is_numeric($entry['duration'] ?? null) ? (int) round((float) $entry['duration']) : null;
        $size = is_numeric($entry['filesize_approx'] ?? null)
            ? (int) $entry['filesize_approx']
            : (is_numeric($entry['filesize'] ?? null) ? (int) $entry['filesize'] : null);

        $maxDuration = (int) config('services.yt_dlp.max_duration_seconds', 1200);
        $reasons = [];

        if ($duration !== null && $duration > $maxDuration) {
            $reasons[] = 'The video is longer than 20 minutes.';
        }

        if ($size !== null && $size > self::VIDEO_MAX_BYTES) {
            $reasons[] = 'The video is larger than 300 MB.';
        }

        return new ScrapedMediaItem(
            kind: 'video',
            url: $pageUrl,
            import_mode: 'yt-dlp',
            preview_url: $this->thumbnailUrl($entry),
            width: is_numeric($entry['width'] ?? null) ? (int) $entry['width'] : null,
            height: is_numeric($entry['height'] ?? null) ? (int) $entry['height'] : null,
            duration: $duration,
            size_bytes: $size,
            too_large: $reasons !== [],
            reason: $reasons === [] ? null : implode(' ', $reasons),
        );
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function thumbnailUrl(array $entry): ?string
    {
        $thumbnail = $entry['thumbnail'] ?? null;

        if (! is_string($thumbnail) || $thumbnail === '') {
            $thumbnails = $entry['thumbnails'] ?? null;
            $last = is_array($thumbnails) ? end($thumbnails) : null;
            $thumbnail = is_array($last) && is_string($last['url'] ?? null) ? $last['url'] : null;
        }

        if (! is_string($thumbnail) || ! str_starts_with(strtolower($thumbnail), 'http')) {
            return null;
        }

        return $thumbnail;
    }

    private function invalid(): ValidationException
    {
        return ValidationException::withMessages([
            'url' => 'The social media link could not be inspected. The platform may require a login, or yt-dlp is not installed.',
        ]);
    }
}
