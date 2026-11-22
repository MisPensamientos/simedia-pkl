<?php

use App\Services\Video\VideoRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

function ffmpegBinary(): ?string
{
    foreach ([
        env('FFMPEG_PATH'),
        'C:\\Users\\User\\AppData\\Local\\ffmpeg\\ffmpeg-9.0.2-essentials_build\\bin\\ffmpeg.exe',
        'C:\\Users\\User\\AppData\\Local\\Microsoft\\WinGet\\Packages\\Gyan.FFmpeg_Microsoft.Winget.Source_8wekyb3d8bbwe\\ffmpeg-8.0.1-full_build\\bin\\ffmpeg.exe',
        'ffmpeg',
    ] as $candidate) {
        if (! is_string($candidate) || $candidate === '') {
            continue;
        }

        $process = new Process([$candidate, '-version']);
        $process->run();

        if ($process->isSuccessful()) {
            return $candidate;
        }
    }

    return null;
}

test('a video is cropped, scaled, and overlaid before it is stored', function () {
    $ffmpeg = ffmpegBinary();

    if ($ffmpeg === null) {
        $this->markTestSkipped('FFmpeg is not installed.');
    }

    $disk = Storage::disk('public');
    $source = 'media/test-source.mp4';
    $overlay = 'media/test-overlay.png';
    $disk->makeDirectory('media');

    $makeVideo = new Process([
        $ffmpeg, '-y', '-f', 'lavfi', '-i', 'color=c=blue:s=320x568:d=1',
        '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $disk->path($source),
    ]);
    $makeVideo->run();
    expect($makeVideo->isSuccessful())->toBeTrue($makeVideo->getErrorOutput());

    $makeOverlay = new Process([
        $ffmpeg, '-y', '-f', 'lavfi', '-i', 'color=c=red@0.4:s=1080x1920:d=1',
        '-frames:v', '1', $disk->path($overlay),
    ]);
    $makeOverlay->run();
    expect($makeOverlay->isSuccessful())->toBeTrue($makeOverlay->getErrorOutput());

    config(['services.ffmpeg.path' => $ffmpeg]);

    $url = (new VideoRenderer)->render(
        $disk->url($source),
        $disk->url($overlay),
        ['start' => 0.0, 'end' => 1.0],
        false,
        '9/16',
    );

    $path = 'media/'.basename(parse_url($url, PHP_URL_PATH) ?? '');
    expect($disk->exists($path))->toBeTrue();
    expect(filesize($disk->path($path)))->toBeGreaterThan(1000);

    $probe = new Process([
        dirname($ffmpeg).DIRECTORY_SEPARATOR.'ffprobe.exe',
        '-v', 'error', '-select_streams', 'v:0',
        '-show_entries', 'stream=width,height',
        '-of', 'csv=p=0', $disk->path($path),
    ]);
    $probe->run();
    expect(trim($probe->getOutput()))->toBe('1080,1920');

    $disk->delete([$source, $overlay, $path]);
});

test('a square Reel renders on a square canvas', function () {
    $ffmpeg = ffmpegBinary();

    if ($ffmpeg === null) {
        $this->markTestSkipped('FFmpeg is not installed.');
    }

    $disk = Storage::disk('public');
    $source = 'media/test-square-source.mp4';
    $overlay = 'media/test-square-overlay.png';
    $disk->makeDirectory('media');

    $makeVideo = new Process([
        $ffmpeg, '-y', '-f', 'lavfi', '-i', 'color=c=blue:s=320x320:d=1',
        '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $disk->path($source),
    ]);
    $makeVideo->run();
    expect($makeVideo->isSuccessful())->toBeTrue($makeVideo->getErrorOutput());

    $makeOverlay = new Process([
        $ffmpeg, '-y', '-f', 'lavfi', '-i', 'color=c=red@0.4:s=1080x1080:d=1',
        '-frames:v', '1', $disk->path($overlay),
    ]);
    $makeOverlay->run();
    expect($makeOverlay->isSuccessful())->toBeTrue($makeOverlay->getErrorOutput());

    config(['services.ffmpeg.path' => $ffmpeg]);

    $url = (new VideoRenderer)->render(
        $disk->url($source),
        $disk->url($overlay),
        ['start' => 0.0, 'end' => 1.0],
        false,
        '1/1',
    );

    $path = 'media/'.basename(parse_url($url, PHP_URL_PATH) ?? '');
    $probe = new Process([
        dirname($ffmpeg).DIRECTORY_SEPARATOR.'ffprobe.exe',
        '-v', 'error', '-select_streams', 'v:0',
        '-show_entries', 'stream=width,height',
        '-of', 'csv=p=0', $disk->path($path),
    ]);
    $probe->run();
    expect(trim($probe->getOutput()))->toBe('1080,1080');

    $disk->delete([$source, $overlay, $path]);
});

test('a video slide renders without an overlay when the template is off', function () {
    $ffmpeg = ffmpegBinary();

    if ($ffmpeg === null) {
        $this->markTestSkipped('FFmpeg is not installed.');
    }

    $disk = Storage::disk('public');
    $source = 'media/test-no-overlay.mp4';
    $disk->makeDirectory('media');
    $makeVideo = new Process([
        $ffmpeg, '-y', '-f', 'lavfi', '-i', 'color=c=blue:s=320x568:d=1',
        '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $disk->path($source),
    ]);
    $makeVideo->run();
    expect($makeVideo->isSuccessful())->toBeTrue($makeVideo->getErrorOutput());

    config(['services.ffmpeg.path' => $ffmpeg]);

    $url = (new VideoRenderer)->render($disk->url($source), null, ['start' => 0.0, 'end' => 1.0], false, '9/16');
    $path = 'media/'.basename(parse_url($url, PHP_URL_PATH) ?? '');

    expect($disk->exists($path))->toBeTrue();
    $disk->delete([$source, $path]);
});

test('an empty overlay string is still rejected', function () {
    expect(fn () => (new VideoRenderer)->render('https://example.test/source.mp4', '', null, false, '9/16'))
        ->toThrow(RuntimeException::class);
});
