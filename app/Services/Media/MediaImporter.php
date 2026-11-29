<?php

namespace App\Services\Media;

use App\Support\HttpUserAgent;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Downloads one chosen candidate and stores it under this application's media disk.
 *
 * The file is streamed to a temporary path, then the bytes themselves decide the MIME and
 * dimensions. A server's Content-Type is never trusted, and the temporary file is removed even
 * when every check fails.
 */
final class MediaImporter
{
    private const IMAGE_MAX_BYTES = 10 * 1024 * 1024;

    private const VIDEO_MAX_BYTES = 300 * 1024 * 1024;

    private const IMAGE_MAX_PIXELS = 40_000_000;

    public function __construct(private readonly UrlSafetyGuard $guard) {}

    /**
     * @return array{path: string, url: string, public_url: string, kind: string, mime: string, size: int, width: ?int, height: ?int}
     */
    public function import(string $url, string $sourceUrl, string $kind, string $importMode): array
    {
        if (! in_array($kind, ['image', 'video'], true) || ! in_array($importMode, ['http', 'yt-dlp'], true)) {
            throw ValidationException::withMessages(['url' => 'The media type is not supported.']);
        }

        $this->guard->assertPublic($url);

        if ($sourceUrl !== '') {
            $this->guard->assertPublic($sourceUrl);
        }

        $directory = storage_path('app/private/media-imports');

        if (! is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        $base = $directory.DIRECTORY_SEPARATOR.'simedia-import-'.Str::ulid();
        $temp = $importMode === 'yt-dlp' ? $base.'.mp4' : $base;

        try {
            if ($importMode === 'yt-dlp') {
                $this->downloadWithYtDlp($url, $temp);
            } else {
                $this->downloadWithHttp($url, $temp, $kind, $sourceUrl);
            }

            [$mime, $extension, $width, $height] = $this->validate($temp, $kind);
            $disk = config('filesystems.media_disk', 'public');
            $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
            $path = 'media/'.Str::ulid().'.'.$extension;
            Storage::disk($disk)->putFileAs('media', new File($temp), basename($path));

            return [
                'path' => $path,
                'url' => '/storage/'.$path,
                'public_url' => Storage::disk($disk)->url($path),
                'kind' => $kind,
                'mime' => $mime,
                'size' => (int) filesize($temp),
                'width' => $width,
                'height' => $height,
            ];
        } finally {
            @unlink($temp);

            foreach (glob($base.'*') ?: [] as $leftover) {
                @unlink($leftover);
            }
        }
    }

    private function downloadWithHttp(string $url, string $temp, string $kind, string $sourceUrl): void
    {
        $limit = $kind === 'image' ? self::IMAGE_MAX_BYTES : self::VIDEO_MAX_BYTES;
        $this->guard->assertPublic($url);
        $headers = [
            'User-Agent' => HttpUserAgent::BROWSER,
            'Accept' => 'image/avif,image/webp,image/apng,image/*,video/*,*/*;q=0.8',
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
        ];

        if ($sourceUrl !== '') {
            $headers['Referer'] = $sourceUrl;
        }

        for ($hop = 0; $hop <= 5; $hop++) {
            $tooLarge = false;

            try {
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'sink' => $temp,
                    'on_headers' => function ($response) use ($limit, &$tooLarge): void {
                        $length = $response->getHeaderLine('Content-Length');

                        if (is_numeric($length) && (int) $length > $limit) {
                            $tooLarge = true;

                            throw new \RuntimeException('The media is too large.');
                        }
                    },
                    'progress' => function (int $downloadTotal, int $downloaded) use ($limit, &$tooLarge): void {
                        if ($downloaded > $limit) {
                            $tooLarge = true;

                            throw new \RuntimeException('The media is too large.');
                        }
                    },
                ])->withHeaders($headers)->timeout(120)->get($url);
            } catch (Throwable $exception) {
                if ($exception instanceof ValidationException) {
                    throw $exception;
                }

                if ($tooLarge || $this->isTooLargeException($exception)) {
                    throw ValidationException::withMessages(['url' => 'The media is too large.']);
                }

                Log::warning('Media import HTTP download failed.', [
                    'url' => $url,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                    'previous' => $exception->getPrevious()?->getMessage(),
                ]);

                throw ValidationException::withMessages(['url' => 'The media could not be downloaded.']);
            }

            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $location = $response->header('Location');

                if (! is_string($location) || trim($location) === '') {
                    throw ValidationException::withMessages(['url' => 'The media redirected without a destination.']);
                }

                $response->toPsrResponse()->getBody()->close();
                unset($response);
                @unlink($temp);
                $url = (string) UriResolver::resolve(new Uri($url), new Uri(trim($location)));
                $this->guard->assertPublic($url);

                continue;
            }

            if (! $response->successful()) {
                Log::warning('Media import HTTP download failed.', [
                    'url' => $url,
                    'status' => $response->status(),
                ]);

                throw ValidationException::withMessages(['url' => 'The media could not be downloaded.']);
            }

            $this->ensureTempFile($response, $temp);

            return;
        }

        throw ValidationException::withMessages(['url' => 'The media redirected too many times.']);
    }

    private function downloadWithYtDlp(string $url, string $temp): void
    {
        $ffmpeg = (string) config('services.ffmpeg.path', 'ffmpeg');
        $command = [
            (string) config('services.yt_dlp.path', 'yt-dlp'),
            '--force-ipv4',
            '--no-playlist',
            '--force-overwrites',
            '--no-part',
            '-f', 'bestvideo[ext=mp4][height<=720]+bestaudio[ext=m4a]/best[ext=mp4][height<=720]/best[ext=mp4]/best',
            '--merge-output-format', 'mp4',
            '--max-filesize', '150M',
            '-o', $temp,
        ];

        if (str_contains($ffmpeg, DIRECTORY_SEPARATOR) || str_contains($ffmpeg, '/')) {
            array_splice($command, 2, 0, ['--ffmpeg-location', dirname($ffmpeg)]);
        }

        $command[] = $url;

        try {
            $result = Process::timeout((int) config('services.yt_dlp.download_timeout', 120))->run($command);
        } catch (Throwable $exception) {
            Log::warning('Media import yt-dlp download failed.', [
                'url' => $url,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages(['url' => 'The video could not be downloaded.']);
        }

        if (! $result->successful() || ! is_file($temp) || filesize($temp) === 0) {
            Log::warning('Media import yt-dlp download failed.', [
                'url' => $url,
                'exit_code' => $result->exitCode(),
            ]);

            throw ValidationException::withMessages(['url' => 'The video could not be downloaded.']);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: ?int, 3: ?int}
     */
    private function validate(string $temp, string $kind): array
    {
        $size = filesize($temp);

        if ($size === false || $size === 0) {
            throw ValidationException::withMessages(['url' => 'The media file is empty.']);
        }

        $mime = @mime_content_type($temp) ?: '';

        if ($kind === 'image') {
            if ($size > self::IMAGE_MAX_BYTES) {
                throw ValidationException::withMessages(['url' => 'The image is larger than 10 MB.']);
            }

            $image = @getimagesize($temp);

            if ($image === false || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw ValidationException::withMessages(['url' => 'The file must be a JPG, PNG, or WebP image.']);
            }

            [$width, $height] = $image;

            if ($width < 1 || $height < 1 || ($width * $height) > self::IMAGE_MAX_PIXELS) {
                throw ValidationException::withMessages(['url' => 'The image dimensions are not supported.']);
            }

            return [$mime, match ($mime) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'jpg',
            }, (int) $width, (int) $height];
        }

        if ($size > self::VIDEO_MAX_BYTES) {
            throw ValidationException::withMessages(['url' => 'The video is larger than 300 MB.']);
        }

        if (! in_array($mime, ['video/mp4', 'video/quicktime'], true)) {
            throw ValidationException::withMessages(['url' => 'The file must be an MP4 or MOV video.']);
        }

        $duration = $this->probeDuration($temp);

        if ($duration !== null && $duration > (int) config('services.yt_dlp.max_duration_seconds', 1200)) {
            throw ValidationException::withMessages(['url' => 'The video is longer than 20 minutes.']);
        }

        return [$mime, $mime === 'video/quicktime' ? 'mov' : 'mp4', null, null];
    }

    private function isTooLargeException(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (str_contains(strtolower($current->getMessage()), 'too large')) {
                return true;
            }
        }

        return false;
    }

    private function ensureTempFile(Response $response, string $temp): void
    {
        // Laravel's HTTP fake does not honour `sink`; the real client does. This keeps the
        // feature testable without weakening the production path.
        if (! is_file($temp) || filesize($temp) === 0) {
            file_put_contents($temp, $response->body());
        }
    }

    private function probeDuration(string $temp): ?int
    {
        $ffmpeg = (string) config('services.ffmpeg.path', 'ffmpeg');
        $probe = preg_match('/ffmpeg(\.exe)?$/i', $ffmpeg) === 1
            ? (string) preg_replace('/ffmpeg(\.exe)?$/i', 'ffprobe$1', $ffmpeg)
            : 'ffprobe';

        try {
            $result = Process::timeout(10)->run([
                $probe,
                '-v', 'error',
                '-show_entries', 'format=duration',
                '-of', 'default=noprint_wrappers=1:nokey=1',
                $temp,
            ]);
        } catch (Throwable) {
            return null;
        }

        $duration = trim($result->output());

        return $result->successful() && is_numeric($duration) ? (int) round((float) $duration) : null;
    }
}
