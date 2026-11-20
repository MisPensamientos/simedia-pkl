<?php

use App\Services\Media\DirectMediaExtractor;
use App\Services\Media\HtmlMediaExtractor;
use App\Services\Media\UrlSafetyGuard;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

function mediaGuard(): UrlSafetyGuard
{
    return new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']);
}

test('a direct image URL becomes one image candidate', function () {
    Http::fake([
        'https://example.test/photo.jpg' => Http::response('', 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => '500000',
        ]),
    ]);

    $item = (new DirectMediaExtractor(mediaGuard()))->tryExtract('https://example.test/photo.jpg');

    expect($item)->not->toBeNull()
        ->and($item->kind)->toBe('image')
        ->and($item->import_mode)->toBe('http')
        ->and($item->size_bytes)->toBe(500000)
        ->and($item->too_large)->toBeFalse()
        ->and($item->toArray())->toHaveKeys([
            'id', 'kind', 'url', 'preview_url', 'width', 'height', 'duration',
            'size_bytes', 'import_mode', 'too_large', 'reason',
        ]);
});

test('a direct video over 300 MB is marked too large', function () {
    Http::fake([
        'https://example.test/video.mp4' => Http::response('', 200, [
            'Content-Type' => 'video/mp4',
            'Content-Length' => '350000000',
        ]),
    ]);

    $item = (new DirectMediaExtractor(mediaGuard()))->tryExtract('https://example.test/video.mp4');

    expect($item?->kind)->toBe('video')
        ->and($item?->too_large)->toBeTrue()
        ->and($item?->reason)->toContain('300 MB');
});

test('an HTML response is not a direct media item', function () {
    Http::fake([
        'https://example.test/article' => Http::response('<html></html>', 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]),
    ]);

    expect((new DirectMediaExtractor(mediaGuard()))->tryExtract('https://example.test/article'))
        ->toBeNull();
});

test('HTML metadata, video sources, JSON-LD, and relative URLs are extracted', function () {
    Http::fake([
        'https://example.test/story' => Http::response(<<<'HTML'
            <html><head>
              <meta property="og:image" content="/img/hero.jpg">
              <meta property="og:video" content="https://cdn.example.test/clip.mp4">
              <meta name="twitter:image" content="https://example.test/twitter.jpg">
              <script type="application/ld+json">{"image": ["https://example.test/ld.jpg"]}</script>
            </head><body>
              <video><source src="https://cdn.example.test/source.mp4"></video>
              <img src="/img/small.jpg" width="32" height="32">
              <img src="/img/medium.jpg" width="600" height="400">
              <img srcset="/img/640.jpg 640w, /img/1280.jpg 1280w, /img/320.jpg 320w">
              <img src="/img/hero.jpg">
            </body></html>
            HTML, 200, ['Content-Type' => 'text/html']),
    ]);

    $items = (new HtmlMediaExtractor(mediaGuard()))->extract('https://example.test/story');
    $urls = array_map(fn ($item) => $item->url, $items);

    expect($urls)->toContain('https://example.test/img/hero.jpg')
        ->and($urls)->toContain('https://cdn.example.test/clip.mp4')
        ->and($urls)->toContain('https://example.test/twitter.jpg')
        ->and($urls)->toContain('https://example.test/ld.jpg')
        ->and($urls)->toContain('https://cdn.example.test/source.mp4')
        ->and($urls)->toContain('https://example.test/img/1280.jpg')
        ->and($urls)->not->toContain('https://example.test/img/small.jpg')
        ->and($urls)->not->toContain('https://example.test/img/320.jpg')
        ->and($urls)->not->toContain('https://example.test/img/640.jpg')
        ->and(array_count_values($urls)['https://example.test/img/hero.jpg'])->toBe(1);
});

test('SVG, data URIs, and unnecessary images are discarded', function () {
    Http::fake([
        'https://example.test/page' => Http::response(<<<'HTML'
            <html><body>
              <img src="/logo.svg">
              <img src="data:image/png;base64,AAAA">
              <img src="/img/one.jpg" width="640">
              <img src="/img/two.jpg" height="640">
            </body></html>
            HTML, 200, ['Content-Type' => 'text/html']),
    ]);

    $items = (new HtmlMediaExtractor(mediaGuard()))->extract('https://example.test/page');

    expect(array_map(fn ($item) => $item->url, $items))->toBe([
        'https://example.test/img/one.jpg',
        'https://example.test/img/two.jpg',
    ]);
});

test('HTML extraction is capped at 24 candidates', function () {
    $images = implode('', array_map(
        fn (int $index): string => '<img src="/img/'.$index.'.jpg" width="640" height="480">',
        range(1, 30),
    ));

    Http::fake([
        'https://example.test/gallery' => Http::response(
            '<html><body>'.$images.'</body></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    expect((new HtmlMediaExtractor(mediaGuard()))->extract('https://example.test/gallery'))
        ->toHaveCount(24);
});

test('relative media URLs resolve against the final redirected page', function () {
    Http::fake([
        'https://example.test/old' => Http::response('', 302, ['Location' => 'https://example.test/new/page']),
        'https://example.test/new/page' => Http::response(
            '<html><body><img src="hero.jpg" width="640" height="480"></body></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    $items = (new HtmlMediaExtractor(mediaGuard()))->extract('https://example.test/old');

    expect(array_map(fn ($item) => $item->url, $items))
        ->toBe(['https://example.test/new/hero.jpg']);
});

test('a page that advertises more than five megabytes is rejected before parsing', function () {
    Http::fake([
        'https://example.test/huge-page' => Http::response('small', 200, [
            'Content-Type' => 'text/html',
            'Content-Length' => (string) (5 * 1024 * 1024 + 1),
        ]),
    ]);

    expect(fn () => (new HtmlMediaExtractor(mediaGuard()))->extract('https://example.test/huge-page'))
        ->toThrow(ValidationException::class);
});
