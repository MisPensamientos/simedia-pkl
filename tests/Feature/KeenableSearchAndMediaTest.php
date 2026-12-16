<?php

use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\ImageGeneration\GoogleImageScraper;
use App\Services\Media\NewsMediaResolver;
use App\Services\Media\UrlSafetyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config([
        'services.search.provider' => 'auto',
        'services.keenable.api_key' => 'keen-test-key',
        'services.keenable.base_url' => 'https://keenable.test',
        'services.keenable.search_mode' => 'realtime',
        'services.keenable.cache_minutes' => 60,
        'services.serper.api_key' => '',
    ]);
});

test('keenable search powers articles reference search and enriches hd media via 4-layer resolver', function () {
    Http::fake([
        'https://keenable.test/v1/search' => function ($request) {
            expect($request->header('X-API-Key')[0] ?? null)->toBe('keen-test-key')
                ->and($request->data()['query'])->toBe('ekonomi kalsel')
                ->and($request->data()['mode'])->toBe('realtime');

            return Http::response([
                'mode' => 'realtime',
                'results' => [
                    [
                        'title' => 'Ekonomi Kalsel Tumbuh 4,97 Persen',
                        'url' => 'https://kalimantanpost.com/2026/11/ekonomi-kalsel-tumbuh/',
                        'description' => 'Pertumbuhan ekonomi Kalsel tetap terjaga.',
                        'snippet' => '# Ekonomi Kalsel Tumbuh',
                        'published_at' => '2026-12-09T05:00:00Z',
                    ],
                    [
                        'title' => 'Harga Kedelai Stabil',
                        'url' => 'https://www.cnnindonesia.com/ekonomi/harga-kedelai',
                        'description' => '',
                        'snippet' => '## Harga Kedelai\nMenteri Perdagangan memastikan stok aman.',
                        'published_at' => '2026-12-09T06:00:00Z',
                    ],
                ],
            ]);
        },
        'https://kalimantanpost.com/2026/11/ekonomi-kalsel-tumbuh/' => Http::response(
            '<html><head><meta property="og:image" content="https://kalimantanpost.com/wp-content/uploads/kp-og-cache/stamped.jpg"></head><body><link href="/wp-content/themes/kp/style.css"></body></html>',
            200,
        ),
        'https://kalimantanpost.com/wp-json/wp/v2/posts*' => Http::response([
            [
                '_embedded' => [
                    'wp:featuredmedia' => [
                        ['source_url' => 'https://kalimantanpost.com/wp-content/uploads/2026/11/clean-photo-300x200.jpg'],
                    ],
                ],
            ],
        ]),
        // Simulate Cloudflare 403 on CNN direct HTTP -> triggers Keenable POST /v1/fetch fallback!
        'https://www.cnnindonesia.com/ekonomi/harga-kedelai' => Http::response('Forbidden', 403),
        'https://keenable.test/v1/fetch' => function ($request) {
            expect($request->data()['urls'])->toBe(['https://www.cnnindonesia.com/ekonomi/harga-kedelai'])
                ->and($request->data()['content']['images'])->toBe(10)
                ->and($request->data()['retrieval']['max_age_hours'])->toBe(0);

            return Http::response([
                'results' => [
                    [
                        'url' => 'https://www.cnnindonesia.com/ekonomi/harga-kedelai',
                        'title' => 'Harga Kedelai Stabil',
                        'content' => 'Menteri Perdagangan memastikan stok aman.',
                        'image' => 'https://akcdn.detik.net.id/visual/2026/12/09/mendag_169.jpeg?w=650&q=90',
                        'images' => [],
                    ],
                ],
            ]);
        },
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'ekonomi kalsel',
            'platform' => 'articles',
        ])
        ->assertOk()
        ->assertJsonPath('meta.cached', false)
        ->assertJsonPath('meta.total', 2)
        // WordPress raw featured media wins over watermarked kp-og-cache and strips -300x200 resize suffix
        ->assertJsonPath('data.0.image_url', 'https://kalimantanpost.com/wp-content/uploads/2026/11/clean-photo.jpg')
        // Cloudflare-blocked CNN falls back to Keenable /v1/fetch and upscales w=650 -> w=1200
        ->assertJsonPath('data.1.image_url', 'https://akcdn.detik.net.id/visual/2026/12/09/mendag_169.jpeg?w=1200&q=90');
});

test('keenable social search scopes queries by site domain', function () {
    Http::fake([
        'https://keenable.test/v1/search' => function ($request) {
            expect($request->data()['site'])->toBe('instagram.com')
                ->and($request->data()['query'])->toBe('Tanah Bumbu');

            return Http::response([
                'mode' => 'pro',
                'results' => [
                    [
                        'title' => 'Explore Tanah Bumbu',
                        'url' => 'https://instagram.com/exploretanahbumbu/reel/abc123',
                        'description' => 'Pantai Pagatan hari ini.',
                        'snippet' => 'Pantai Pagatan hari ini.',
                    ],
                ],
            ]);
        },
        'https://instagram.com/exploretanahbumbu/reel/abc123' => Http::response('<html></html>', 403),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'Tanah Bumbu',
            'platform' => 'instagram',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.platform', 'instagram')
        ->assertJsonPath('data.0.source', '@exploretanahbumbu');
});

test('news media resolver upscales indonesian news cdn urls and skips icons or avatars', function () {
    $resolver = app(NewsMediaResolver::class);

    expect($resolver->upscaleUrl('https://akcdn.detik.net.id/visual/2026/12/04/foto_169.jpeg?w=650&q=90'))
        ->toBe('https://akcdn.detik.net.id/visual/2026/12/04/foto_169.jpeg?w=1200&q=90')
        ->and($resolver->upscaleUrl('https://img.antaranews.com/cache/800x533/2026/09/26/foto.jpg'))
        ->toBe('https://img.antaranews.com/cache/1200x800/2026/09/26/foto.jpg')
        ->and($resolver->upscaleUrl('https://asset.kompas.com/crops/abc/0x0:1000x667/750x500/data/photo/2026/foto.jpg'))
        ->toBe('https://asset.kompas.com/crops/abc/0x0:1000x667/1200x800/data/photo/2026/foto.jpg');

    $html = <<<'HTML'
<html>
  <head>
    <meta property="og:image" content="https://example.id/media/hero.jpg">
  </head>
  <body>
    <article>
      <img src="https://example.id/avatar/author.jpg" width="64" height="64">
      <figure><img data-src="https://example.id/media/gallery-1.jpg" src="data:image/gif;base64,R0lGODlhAQABAAAAACw="></figure>
      <figure><img srcset="https://example.id/media/gallery-2-small.jpg 400w, https://example.id/media/gallery-2-hd.jpg 1200w"></figure>
    </article>
  </body>
</html>
HTML;

    $images = $resolver->extractImagesFromHtml($html, 'https://example.id/berita/test');

    expect($images)->toBe([
        'https://example.id/media/hero.jpg',
        'https://example.id/media/gallery-1.jpg',
        'https://example.id/media/gallery-2-hd.jpg',
    ]);
});

test('reference scrape falls back to keenable fetch when publisher blocks direct http with 403', function () {
    app()->instance(
        UrlSafetyGuard::class,
        new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']),
    );

    Http::fake([
        'https://blocked-news.id/ekonomi/ekspor-kalsel' => Http::response('Cloudflare Blocked', 403),
        'https://keenable.test/v1/fetch' => Http::response([
            'results' => [
                [
                    'url' => 'https://blocked-news.id/ekonomi/ekspor-kalsel',
                    'title' => 'Ekspor Kalsel Naik Tajam',
                    'author' => 'Redaksi Kalsel',
                    'published_at' => '2026-12-09T05:00:00Z',
                    'content' => "# Ekspor Kalsel Naik Tajam\nPengiriman komoditas dari Tanah Bumbu meningkat 20 persen.",
                    'image' => null,
                    'images' => [],
                ],
            ],
        ]),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/references/scrape', [
            'url' => 'https://blocked-news.id/ekonomi/ekspor-kalsel',
        ])
        ->assertOk()
        ->assertJsonPath('data.title', 'Ekspor Kalsel Naik Tajam')
        ->assertJsonPath('data.source', 'Redaksi Kalsel')
        ->assertJsonPath('data.type', 'Article');
});

test('storing a draft accepts local http storage media urls while rejecting javascript and third-party http urls', function () {
    config(['app.url' => 'http://media-management-tools.test']);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $localUrl = 'http://media-management-tools.test/storage/media/scraped/photo.jpg';

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Berita Daerah Kalsel',
        'content_type' => 'Single Image',
        'headline' => 'Headline Berita',
        'caption' => 'Ringkasan berita.',
        'hashtags' => ['#kalsel'],
        'media_url' => $localUrl,
        'slide_media_urls' => [$localUrl],
        'targets' => [[
            'account_id' => $account->id,
            'template_id' => 'simedia-single-portal',
            'media_urls' => [$localUrl],
        ]],
        'draft_ready' => false,
    ])->assertCreated()
        ->assertJsonPath('data.media_url', $localUrl);

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Unsafe',
        'content_type' => 'Single Image',
        'headline' => 'h',
        'caption' => 'c',
        'hashtags' => [],
        'media_url' => 'http://evil.example/insecure.jpg',
    ])->assertUnprocessable()->assertJsonValidationErrors(['media_url']);
});

test('google image scraper uses keenable news media resolver when serper key is absent', function () {
    config([
        'services.image_generation.google_vision_filter' => false,
    ]);

    $gd = imagecreatetruecolor(800, 600);
    imagefilledrectangle($gd, 0, 0, 800, 600, imagecolorallocate($gd, 40, 120, 180));
    ob_start();
    imagejpeg($gd, null, 85);
    $jpegBytes = (string) ob_get_clean();
    imagedestroy($gd);

    app()->instance(
        UrlSafetyGuard::class,
        new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']),
    );

    Http::fake([
        'https://keenable.test/v1/search' => Http::response([
            'mode' => 'pro',
            'results' => [
                [
                    'title' => 'Ekspor Nikel Tanah Bumbu',
                    'url' => 'https://kalsel-news.example/ekspor-nikel',
                    'description' => 'Pelepasan ekspor perdana.',
                ],
            ],
        ]),
        'https://kalsel-news.example/ekspor-nikel' => Http::response(
            '<html><head><meta property="og:image" content="https://cdn.kalsel-news.example/ekspor-hd.jpg"></head></html>',
            200,
        ),
        'https://cdn.kalsel-news.example/ekspor-hd.jpg' => Http::response(
            $jpegBytes,
            200,
            ['Content-Type' => 'image/jpeg'],
        ),
    ]);

    $scraper = app(GoogleImageScraper::class);
    $usedUrls = [];
    $usedHashes = [];
    $usedThumbs = [];

    expect($scraper->isConfigured())->toBeTrue();

    $image = $scraper->fetch('ekspor nikel tanah bumbu', $usedUrls, $usedHashes, $usedThumbs);

    expect($image->contents)->not->toBeEmpty()
        ->and($usedUrls)->toContain('https://cdn.kalsel-news.example/ekspor-hd.jpg');
});
