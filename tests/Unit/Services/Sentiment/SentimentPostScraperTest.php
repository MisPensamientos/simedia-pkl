<?php

use App\Services\Media\MediaImporter;
use App\Services\Media\UrlSafetyGuard;
use App\Services\Media\YtDlpMediaExtractor;
use App\Services\Sentiment\SentimentPostScraper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

function sentimentGuard(): UrlSafetyGuard
{
    return new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']);
}

function sentimentImporter(): MediaImporter
{
    return new MediaImporter(sentimentGuard());
}

function sentimentPng(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
}

test('a private URL is rejected', function () {
    expect(fn () => (new SentimentPostScraper(sentimentGuard(), new YtDlpMediaExtractor, sentimentImporter()))
        ->scrape('http://127.0.0.1/post'))
        ->toThrow(ValidationException::class);
});

test('a social post is scraped through yt-dlp and gets a local cover', function () {
    Storage::fake('public');
    Http::fake([
        'https://cdn.example.test/thumb.jpg' => Http::response(sentimentPng(), 200, ['Content-Type' => 'image/png']),
    ]);
    Process::fake([
        '*' => Process::result(json_encode([
            'id' => 'yt-1',
            'title' => 'A public video',
            'description' => 'A description with #kalteng and #news.',
            'uploader' => '@sample.news',
            'like_count' => 120,
            'comment_count' => 8,
            'timestamp' => 1760000000,
            'thumbnail' => 'https://cdn.example.test/thumb.jpg',
            'webpage_url' => 'https://www.youtube.com/watch?v=yt-1',
            'ext' => 'mp4',
        ])),
    ]);

    $post = (new SentimentPostScraper(sentimentGuard(), new YtDlpMediaExtractor, sentimentImporter()))
        ->scrape('https://www.youtube.com/watch?v=yt-1');

    expect($post->platform)->toBe('youtube')
        ->and($post->author)->toBe('@sample.news')
        ->and($post->caption)->toContain('A public video')
        ->and($post->caption)->toContain('A description')
        ->and($post->hashtags)->toBe(['kalteng', 'news'])
        ->and($post->likes)->toBe(120)
        ->and($post->comments)->toBe(8)
        ->and($post->imageUrls)->toHaveCount(1)
        ->and($post->publishedAt)->not->toBeNull();
});

test('a web article parses OpenGraph and article text', function () {
    Storage::fake('public');
    Http::fake([
        'https://cdn.example.test/story.jpg' => Http::response(sentimentPng(), 200, ['Content-Type' => 'image/png']),
        'https://example.test/story' => Http::response(<<<'HTML'
            <html><head>
              <meta property="og:title" content="A city story">
              <meta property="og:description" content="A description with #city.">
              <meta property="og:site_name" content="Example News">
              <meta property="og:image" content="https://cdn.example.test/story.jpg">
              <meta property="article:published_time" content="2026-11-20T08:00:00+00:00">
            </head><body><article><p>First paragraph.</p><p>Second paragraph.</p></article></body></html>
            HTML, 200, ['Content-Type' => 'text/html']),
    ]);

    $post = (new SentimentPostScraper(sentimentGuard(), new YtDlpMediaExtractor, sentimentImporter()))
        ->scrape('https://example.test/story');

    expect($post->platform)->toBe('web')
        ->and($post->author)->toBe('Example News')
        ->and($post->caption)->toContain('A description')
        ->and($post->hashtags)->toBe(['city'])
        ->and($post->imageUrls)->toHaveCount(1)
        ->and($post->publishedAt)->toStartWith('2026-11-20');
});

test('a page without title or caption is rejected', function () {
    Http::fake([
        'https://example.test/empty' => Http::response('<html><body></body></html>', 200, ['Content-Type' => 'text/html']),
    ]);

    expect(fn () => (new SentimentPostScraper(sentimentGuard(), new YtDlpMediaExtractor, sentimentImporter()))
        ->scrape('https://example.test/empty'))
        ->toThrow(ValidationException::class, 'The link contains no readable caption or text to analyze.');
});

test('a failed cover download keeps the scraped post', function () {
    Http::fake([
        'https://example.test/story' => Http::response('<html><head><meta property="og:title" content="Story"></head><body><img src="https://cdn.example.test/nope.jpg"></body></html>', 200, ['Content-Type' => 'text/html']),
        'https://cdn.example.test/nope.jpg' => Http::response('', 403),
    ]);

    $post = (new SentimentPostScraper(sentimentGuard(), new YtDlpMediaExtractor, sentimentImporter()))
        ->scrape('https://example.test/story');

    expect($post->imageUrls)->toBe([]);
});
