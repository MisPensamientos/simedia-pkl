<?php

use App\Services\Instagram\ApifyInstagramClient;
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

test('a social post falls back to yt-dlp with fast metadata flags when oEmbed fails', function () {
    Storage::fake('public');
    Http::fake([
        'https://www.youtube.com/oembed*' => Http::response('', 404),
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

    Process::assertRan(fn ($process): bool => is_array($process->command)
        && in_array('--ignore-config', $process->command, true)
        && in_array('--no-warnings', $process->command, true)
        && in_array('--no-check-formats', $process->command, true)
        && in_array('--socket-timeout', $process->command, true)
        && in_array('8', $process->command, true));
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
        'https://example.test/story' => Http::response('<html><head><meta property="og:title" content="A story title long enough to analyze"></head><body><img src="https://cdn.example.test/nope.jpg"></body></html>', 200, ['Content-Type' => 'text/html']),
        'https://cdn.example.test/nope.jpg' => Http::response('', 403),
    ]);

    $post = (new SentimentPostScraper(sentimentGuard(), new YtDlpMediaExtractor, sentimentImporter()))
        ->scrape('https://example.test/story');

    expect($post->imageUrls)->toBe([]);
});

function sentimentScraper(?ApifyInstagramClient $apify = null): SentimentPostScraper
{
    return new SentimentPostScraper(
        sentimentGuard(),
        new YtDlpMediaExtractor,
        sentimentImporter(),
        $apify ?? new ApifyInstagramClient,
    );
}

test('an instagram photo post falls back to Apify and keeps its full caption', function () {
    Storage::fake('public');
    Http::fake([
        'https://cdn.example.test/ig.jpg' => Http::response(sentimentPng(), 200, ['Content-Type' => 'image/png']),
    ]);
    Process::fake(['*' => Process::result('', 'yt-dlp cannot read photos', 1)]);

    $apify = Mockery::mock(ApifyInstagramClient::class);
    $apify->shouldReceive('fetchPostByUrl')->once()->andReturn([
        'shortCode' => 'DF9XLACTJ0T',
        'caption' => 'A full Instagram caption with context.',
        'ownerUsername' => 'sample.news',
        'likesCount' => 88,
        'commentsCount' => 4,
        'timestamp' => '2026-11-20T08:00:00.000Z',
        'displayUrl' => 'https://cdn.example.test/ig.jpg',
        'type' => 'Image',
    ]);

    $post = sentimentScraper($apify)->scrape('https://www.instagram.com/p/Df9xLacTj0T/');

    expect($post->platform)->toBe('instagram')
        ->and($post->caption)->toBe('A full Instagram caption with context.')
        ->and($post->author)->toBe('sample.news')
        ->and($post->likes)->toBe(88)
        ->and($post->comments)->toBe(4)
        ->and($post->imageUrls)->toHaveCount(1);
});

test('an unreadable instagram post is rejected instead of becoming a web shell', function () {
    Process::fake(['*' => Process::result('', 'login required', 1)]);
    $apify = Mockery::mock(ApifyInstagramClient::class);
    $apify->shouldReceive('fetchPostByUrl')->once()->andThrow(new RuntimeException('Apify refused'));

    expect(fn () => sentimentScraper($apify)->scrape('https://www.instagram.com/p/private/'))
        ->toThrow(ValidationException::class, 'The Instagram post could not be read.');
});

test('tiktok uses its public oEmbed fast-path without spawning yt-dlp', function () {
    Storage::fake('public');
    Process::fake();
    Http::fake([
        'https://www.tiktok.com/oembed*' => Http::response([
            'title' => 'A public TikTok caption',
            'author_name' => 'sample.tiktok',
            'thumbnail_url' => 'https://cdn.example.test/tiktok.jpg',
        ], 200),
        'https://cdn.example.test/tiktok.jpg' => Http::response(sentimentPng(), 200, ['Content-Type' => 'image/png']),
    ]);

    $post = sentimentScraper()->scrape('https://www.tiktok.com/@sample/video/123');

    expect($post->platform)->toBe('tiktok')
        ->and($post->caption)->toContain('A public TikTok caption')
        ->and($post->author)->toBe('sample.tiktok')
        ->and($post->imageUrls)->toHaveCount(1);

    Process::assertNothingRan();
});

test('deferMedia skips synchronous cover and video downloads and returns pending media metadata', function () {
    Process::fake();
    Http::fake([
        'https://www.tiktok.com/oembed*' => Http::response([
            'title' => 'Fast deferred TikTok caption',
            'author_name' => 'sample.tiktok',
            'thumbnail_url' => 'https://cdn.example.test/tiktok.jpg',
            'thumbnail_width' => 720,
            'thumbnail_height' => 1280,
        ], 200),
    ]);

    $post = sentimentScraper()->scrape('https://www.tiktok.com/@sample/video/456', deferMedia: true);

    expect($post->imageUrls)->toBe(['https://cdn.example.test/tiktok.jpg'])
        ->and($post->videoUrl)->toBeNull()
        ->and($post->pendingCoverUrl)->toBe('https://cdn.example.test/tiktok.jpg')
        ->and($post->pendingVideoUrl)->toBe('https://www.tiktok.com/@sample/video/456')
        ->and($post->pendingVideoImportMode)->toBe('yt-dlp')
        ->and($post->aspect)->toBe('9/16');

    Process::assertNothingRan();
    Http::assertSentCount(1);
});

test('a google imgres URL unwraps to its article and rejects a private imgrefurl', function () {
    Http::fake([
        'https://news.example.com/article' => Http::response('<html><head><meta property="og:title" content="An article title long enough"></head></html>', 200, ['Content-Type' => 'text/html']),
    ]);

    $post = sentimentScraper()->scrape('https://www.google.com/imgres?imgrefurl=https%3A%2F%2Fnews.example.com%2Farticle');
    expect($post->url)->toBe('https://news.example.com/article');

    expect(fn () => sentimentScraper()->scrape('https://www.google.com/imgres?imgrefurl=http%3A%2F%2F127.0.0.1%2Fsecret'))
        ->toThrow(ValidationException::class);
});

test('a shell page with only the platform name is rejected', function () {
    Http::fake([
        'https://example.test/shell' => Http::response('<html><head><title>Instagram</title></head></html>', 200, ['Content-Type' => 'text/html']),
    ]);

    expect(fn () => sentimentScraper()->scrape('https://example.test/shell'))
        ->toThrow(ValidationException::class, 'The post could not be read. It may be private or require a login.');
});

test('a page without og:image still takes a JSON-LD cover', function () {
    Storage::fake('public');
    Http::fake([
        'https://example.test/article' => Http::response(<<<'HTML'
            <html><head>
              <meta property="og:title" content="An article with a JSON-LD image">
              <script type="application/ld+json">{"image":{"url":"https://cdn.example.test/ld.jpg"}}</script>
            </head></html>
            HTML, 200, ['Content-Type' => 'text/html']),
        'https://cdn.example.test/ld.jpg' => Http::response(sentimentPng(), 200, ['Content-Type' => 'image/png']),
    ]);

    $post = sentimentScraper()->scrape('https://example.test/article');

    expect($post->imageUrls)->toHaveCount(1)
        ->and($post->aspect)->toBe('1/1');
});

test('aspect ratio classification maps common social and web dimensions', function () {
    expect(SentimentPostScraper::classifyAspect(1080, 1920))->toBe('9/16')
        ->and(SentimentPostScraper::classifyAspect(1080, 1350))->toBe('4/5')
        ->and(SentimentPostScraper::classifyAspect(1080, 1440))->toBe('4/5')
        ->and(SentimentPostScraper::classifyAspect(1080, 1080))->toBe('1/1')
        ->and(SentimentPostScraper::classifyAspect(1200, 630))->toBe('16/9')
        ->and(SentimentPostScraper::classifyAspect(null, null))->toBeNull();
});

test('an Instagram post scraped via Apify returns aspect from dimensions metadata when cover download fails', function () {
    Http::fake([
        'https://cdn.example.test/square.jpg' => Http::response('', 403),
    ]);

    $apify = Mockery::mock(ApifyInstagramClient::class);
    $apify->shouldReceive('fetchPostByUrl')->once()->andReturn([
        'shortCode' => 'SQ12345',
        'ownerUsername' => 'folkative',
        'caption' => 'A square post caption with enough text to analyze.',
        'displayUrl' => 'https://cdn.example.test/square.jpg',
        'dimensionsWidth' => 1080,
        'dimensionsHeight' => 1080,
        'type' => 'Image',
    ]);

    $post = sentimentScraper($apify)->scrape('https://www.instagram.com/p/SQ12345/');

    expect($post->aspect)->toBe('1/1')
        ->and($post->shortCode)->toBe('SQ12345');
});

test('scraping an instagram video via Apify saves its local video_url when available', function () {
    Storage::fake('public');
    config(['filesystems.media_disk' => 'public']);

    // Minimal valid ISO Base Media (MP4) ftyp box recognized by finfo as video/mp4.
    $mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

    Http::fake([
        'https://cdn.example.com/reel-thumb.jpg' => Http::response(sentimentPng(), 200, ['Content-Type' => 'image/png']),
        'https://cdn.example.com/reel.mp4' => Http::response($mp4, 200, ['Content-Type' => 'video/mp4']),
    ]);

    $apify = Mockery::mock(ApifyInstagramClient::class);
    $apify->shouldReceive('fetchPostByUrl')
        ->once()
        ->andReturn([
            'shortCode' => 'VID12345',
            'caption' => 'Video post caption about local Wi-Fi.',
            'ownerUsername' => 'youhadmeatllm',
            'displayUrl' => 'https://cdn.example.com/reel-thumb.jpg',
            'videoUrl' => 'https://cdn.example.com/reel.mp4',
            'type' => 'Video',
            'dimensionsWidth' => 1080,
            'dimensionsHeight' => 1920,
        ]);

    $post = sentimentScraper($apify)->scrape('https://www.instagram.com/p/VID12345/');

    expect($post->type)->toBe('Video')
        ->and($post->imageUrls)->toHaveCount(1)
        ->and($post->videoUrl)->not->toBeNull()
        ->and($post->videoUrl)->toContain('/storage/media/')
        ->and($post->videoUrl)->toEndWith('.mp4');
});

test('an anti-bot challenge page is rejected with a clear manual entry hint', function () {
    Http::fake([
        'https://example.test/blocked' => Http::response(
            '<html><head><title>One moment, please...</title></head><body><p>One moment, please...</p></body></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    expect(fn () => sentimentScraper()->scrape('https://example.test/blocked'))
        ->toThrow(ValidationException::class, 'anti-bot protection');
});

test('a web article skips header logos and extracts lazy-loaded article images', function () {
    Storage::fake('public');
    Http::fake([
        'https://example.test/news-story' => Http::response(<<<'HTML'
            <html><head><title>Proyek Kereta Api Kalimantan Masuk Babak Baru</title></head>
            <body>
              <header><img src="https://cdn.example.test/site-logo.png" class="brand-logo" /></header>
              <article>
                <figure><img src="data:image/svg+xml;base64,PHN2Zz4=" data-src="https://cdn.example.test/hero-photo.jpg" /></figure>
                <p>Proyek kereta api di Kalimantan memasuki tahap persiapan baru dengan melibatkan konsorsium strategis.</p>
              </article>
            </body></html>
            HTML, 200, ['Content-Type' => 'text/html']),
        'https://cdn.example.test/hero-photo.jpg' => Http::response(sentimentPng(), 200, ['Content-Type' => 'image/png']),
    ]);

    $post = sentimentScraper()->scrape('https://example.test/news-story', deferMedia: true);

    expect($post->imageUrls)->toBe(['https://cdn.example.test/hero-photo.jpg'])
        ->and($post->pendingCoverUrl)->toBe('https://cdn.example.test/hero-photo.jpg')
        ->and($post->caption)->toContain('Proyek kereta api di Kalimantan');
});
