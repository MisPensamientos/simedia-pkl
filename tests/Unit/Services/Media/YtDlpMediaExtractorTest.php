<?php

use App\Services\Media\YtDlpMediaExtractor;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

function ytDlpVideo(array $overrides = []): array
{
    return array_merge([
        'id' => 'video-1',
        'title' => 'A social video',
        'duration' => 45,
        'width' => 720,
        'height' => 1280,
        'filesize_approx' => 8_000_000,
        'webpage_url' => 'https://www.youtube.com/watch?v=video-1',
        'thumbnail' => 'https://cdn.example.test/thumb.jpg',
    ], $overrides);
}

test('social media hosts are recognized', function (string $url) {
    expect((new YtDlpMediaExtractor)->supports($url))->toBeTrue();
})->with([
    'https://www.youtube.com/watch?v=abc',
    'https://youtu.be/abc',
    'https://www.tiktok.com/@user/video/1',
    'https://www.instagram.com/reel/abc/',
    'https://x.com/user/status/1',
    'https://twitter.com/user/status/1',
    'https://www.facebook.com/watch/?v=1',
    'https://fb.watch/abc/',
    'https://www.threads.net/@user/post/1',
    'https://vimeo.com/1',
]);

test('an ordinary news host is not a social media host', function () {
    expect((new YtDlpMediaExtractor)->supports('https://kompas.com/story/1'))->toBeFalse();
});

test('a social video and its thumbnail become candidates', function () {
    Process::fake([
        '*' => Process::result(json_encode(ytDlpVideo())),
    ]);

    $items = (new YtDlpMediaExtractor)->extract('https://www.youtube.com/watch?v=video-1');

    expect($items)->toHaveCount(2)
        ->and($items[0]->kind)->toBe('video')
        ->and($items[0]->import_mode)->toBe('yt-dlp')
        ->and($items[0]->duration)->toBe(45)
        ->and($items[0]->too_large)->toBeFalse()
        ->and($items[1]->kind)->toBe('image')
        ->and($items[1]->import_mode)->toBe('http')
        ->and($items[1]->url)->toBe('https://cdn.example.test/thumb.jpg');
});

test('a video longer than 20 minutes or larger than 300 MB is marked too large', function () {
    Process::fake([
        '*' => Process::result(json_encode(ytDlpVideo([
            'duration' => 1500,
            'filesize_approx' => 350_000_000,
        ]))),
    ]);

    $video = (new YtDlpMediaExtractor)->extract('https://www.youtube.com/watch?v=video-1')[0];

    expect($video->too_large)->toBeTrue()
        ->and($video->reason)->toContain('20 minutes')
        ->and($video->reason)->toContain('300 MB');
});

test('a failed yt-dlp run becomes a clean validation error', function () {
    Process::fake([
        '*' => Process::result('', 'ERROR: login required', 1),
    ]);

    expect(fn () => (new YtDlpMediaExtractor)->extract('https://www.instagram.com/reel/abc/'))
        ->toThrow(ValidationException::class);
});
