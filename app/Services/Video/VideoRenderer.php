<?php

namespace App\Services\Video;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Renders one Reel: crop the source video, scale it to the canvas, then lay the transparent
 * template over it. The source edge is cropped by one pixel because some recordings carry a
 * bright border that would otherwise read as a line between the video and the template.
 */
class VideoRenderer
{
    private const CANVAS_WIDTH = 1080;

    /** @var array<int, string> */
    private array $temporaryFiles = [];

    /**
     * @param  array{start: float, end: float}|null  $clip
     */
    public function render(
        string $sourceUrl,
        ?string $overlayUrl,
        ?array $clip,
        bool $keepAudio,
        string $aspect,
    ): string {
        if ($overlayUrl !== null && trim($overlayUrl) === '') {
            throw new RuntimeException('A video slide needs its template overlay before it can publish.');
        }

        [$width, $height] = $this->canvasSize($aspect);
        $start = max(0.0, (float) ($clip['start'] ?? 0));
        $end = (float) ($clip['end'] ?? 0);
        $duration = $end > $start ? $end - $start : null;

        $source = $this->localPath($sourceUrl, 'source-video');
        $overlay = null;

        if ($overlayUrl !== null) {
            $overlay = $this->localPath($overlayUrl, 'template-overlay');
            $overlaySize = @getimagesize($overlay);

            if ($overlaySize === false || $overlaySize[0] !== $width || $overlaySize[1] !== $height) {
                throw new RuntimeException('The template overlay does not match the selected video aspect. Save the draft again.');
            }
        }

        $output = $this->temporaryPath('rendered-video', 'mp4');

        try {
            $baseGraph = sprintf(
                '[0:v]crop=iw-2:ih-2:1:1,scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d',
                $width,
                $height,
                $width,
                $height,
            );
            $graph = $overlay === null
                ? $baseGraph.'[out]'
                : $baseGraph.'[base];[base][1:v]overlay=0:0:format=auto[out]';
            $inputs = ['-i', $source];

            if ($overlay !== null) {
                $inputs[] = '-i';
                $inputs[] = $overlay;
            }

            $command = [
                (string) config('services.ffmpeg.path', 'ffmpeg'),
                '-y',
                '-ss', (string) $start,
                ...$inputs,
                '-filter_complex', $graph,
                '-map', '[out]',
            ];

            if ($duration !== null) {
                $command[] = '-t';
                $command[] = (string) $duration;
            }

            if ($keepAudio) {
                array_push($command, '-map', '0:a?', '-c:a', 'aac', '-b:a', '128k');
            } else {
                $command[] = '-an';
            }

            array_push(
                $command,
                '-c:v', 'libx264',
                '-preset', 'medium',
                '-crf', '20',
                '-pix_fmt', 'yuv420p',
                '-movflags', '+faststart',
                $output,
            );

            $process = new Process($command);
            $process->setTimeout(180);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException('The video could not be rendered: '.trim($process->getErrorOutput()));
            }

            if (! is_file($output) || filesize($output) === 0) {
                throw new RuntimeException('The video renderer produced no output.');
            }

            $disk = config('filesystems.media_disk', 'public');
            $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
            $path = 'media/'.Str::ulid().'.mp4';
            Storage::disk($disk)->put($path, (string) file_get_contents($output));

            return Storage::disk($disk)->url($path);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function canvasSize(string $aspect): array
    {
        return match ($aspect) {
            '4/5' => [self::CANVAS_WIDTH, 1350],
            '9/16' => [self::CANVAS_WIDTH, 1920],
            '16/9' => [self::CANVAS_WIDTH, 608],
            default => [self::CANVAS_WIDTH, 1080],
        };
    }

    private function localPath(string $url, string $prefix): string
    {
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $base = rtrim((string) Storage::disk($disk)->url(''), '/');
        $path = parse_url($url, PHP_URL_PATH);
        $mediaPath = is_string($path) ? ltrim($path, '/') : '';

        if (str_starts_with($mediaPath, 'storage/media/')) {
            $local = Storage::disk($disk)->path(substr($mediaPath, strlen('storage/')));
            if (is_file($local)) {
                return $local;
            }
        }

        if ($base !== '' && str_starts_with($url, $base.'/')) {
            $local = Storage::disk($disk)->path(substr($url, strlen($base) + 1));
            if (is_file($local)) {
                return $local;
            }
        }

        $response = Http::timeout(60)->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("The renderer could not download {$prefix} media.");
        }

        $path = $this->temporaryPath($prefix, 'bin');
        file_put_contents($path, $response->body());

        return $path;
    }

    private function temporaryPath(string $prefix, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        if ($path === false) {
            throw new RuntimeException('The renderer could not create a temporary file.');
        }

        $path = $path.'.'.$extension;
        @unlink(substr($path, 0, -strlen('.'.$extension)));
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function cleanUp(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        $this->temporaryFiles = [];
    }
}
