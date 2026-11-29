<?php

use App\Models\User;
use App\Services\Media\UrlSafetyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config([
        'services.serper.api_key' => 'serper-test-key',
        'services.serper.base_url' => 'https://serper.test',
        'services.serper.country' => 'id',
        'services.serper.language' => 'id',
        'services.serper.cache_minutes' => 30,
    ]);
});

test('guests are redirected from the search page', function () {
    $this->get('/simedia/search')->assertRedirect('/login');
});

test('signed in users can open the search page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/simedia/search')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('search')
            ->where('configured', true));
});

test('article search queries serper news endpoint and caches results', function () {
    $calls = 0;

    Http::fake([
        'https://serper.test/news' => function ($request) use (&$calls) {
            $calls++;
            expect($request->header('X-API-KEY')[0] ?? null)->toBe('serper-test-key')
                ->and($request->data()['q'])->toBe('inflasi pangan')
                ->and($request->data()['gl'])->toBe('id');

            return Http::response([
                'news' => [
                    [
                        'title' => 'Inflasi Pangan Terkendali di Awal Tahun',
                        'link' => 'https://www.kompas.com/read/inflasi-pangan',
                        'snippet' => 'Harga beras dan cabai mulai stabil.',
                        'source' => 'Kompas.com',
                        'date' => '2 jam lalu',
                        'imageUrl' => 'https://cdn.kompas.com/photo.jpg',
                    ],
                ],
            ]);
        },
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'inflasi pangan',
            'platform' => 'articles',
        ])
        ->assertOk()
        ->assertJsonPath('meta.cached', false)
        ->assertJsonPath('data.0.platform', 'article')
        ->assertJsonPath('data.0.source', 'Kompas.com');

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'inflasi pangan',
            'platform' => 'articles',
        ])
        ->assertOk()
        ->assertJsonPath('meta.cached', true);

    expect($calls)->toBe(1);
});

test('social search scopes serper organic query to the chosen platform', function () {
    Http::fake([
        'https://serper.test/search' => function ($request) {
            expect($request->data()['q'])->toBe('site:instagram.com banjarmasin');

            return Http::response([
                'organic' => [
                    [
                        'title' => 'Info Banjarmasin Terkini',
                        'link' => 'https://www.instagram.com/narvianews/p/abc123/',
                        'snippet' => 'Laporan terbaru dari Banjarmasin.',
                        'date' => '1 hari lalu',
                    ],
                ],
            ]);
        },
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'banjarmasin',
            'platform' => 'instagram',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.platform', 'instagram')
        ->assertJsonPath('data.0.source', '@narvianews');
});

test('social search uses serper videos endpoint with thumbnails for video platforms', function () {
    Http::fake([
        'https://serper.test/videos' => Http::sequence()
            ->push([
                'videos' => [
                    [
                        'title' => 'Reel Instagram',
                        'link' => 'https://www.instagram.com/reel/ABC123/',
                        'snippet' => 'Cuplikan reel.',
                        'imageUrl' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ig1',
                    ],
                ],
            ])
            ->push([
                'videos' => [
                    [
                        'title' => 'Video TikTok',
                        'link' => 'https://www.tiktok.com/@warga/video/123456',
                        'snippet' => 'Cuplikan TikTok.',
                        'imageUrl' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:tt1',
                    ],
                ],
            ]),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'haji isam',
            'platform' => 'instagram',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.image_url', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ig1');

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'haji isam',
            'platform' => 'tiktok',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.image_url', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:tt1');
});

test('all platform search prioritizes articles before social posts', function () {
    Http::fake([
        'https://serper.test/news' => Http::response([
            'news' => [
                [
                    'title' => 'Artikel Utama',
                    'link' => 'https://www.detik.com/read/1',
                    'snippet' => 'Ringkasan artikel.',
                    'source' => 'Detik.com',
                ],
            ],
        ]),
        'https://serper.test/search' => Http::response([
            'organic' => [
                [
                    'title' => 'Video TikTok',
                    'link' => 'https://www.tiktok.com/@warga/video/123',
                    'snippet' => 'Cuplikan video.',
                ],
            ],
        ]),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'banjir',
            'platform' => 'all',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.platform', 'article')
        ->assertJsonPath('data.1.platform', 'tiktok')
        ->assertJsonPath('data.1.source', '@warga');
});

test('missing serper api key returns a clean 503 error', function () {
    config(['services.serper.api_key' => '']);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'ekonomi',
            'platform' => 'articles',
        ])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Search API (SERPER_API_KEY) is not configured on this server.');
});

test('article search upgrades low-res thumbnails with high-res og:image from the article page', function () {
    Http::fake([
        'https://serper.test/news' => Http::response([
            'news' => [
                [
                    'title' => 'Berita Nasional',
                    'link' => 'https://www.kompas.com/read/berita-nasional',
                    'snippet' => 'Ringkasan.',
                    'source' => 'Kompas.com',
                    'imageUrl' => 'https://encrypted-tbn0.gstatic.com/images?q=lowres',
                ],
            ],
        ]),
        'https://www.kompas.com/read/berita-nasional' => Http::response(
            '<html><head><meta property="og:image" content="https://asset.kompas.com/crops/highres-1200x675.jpg"></head></html>',
            200,
        ),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/search/references', [
            'keyword' => 'berita nasional',
            'platform' => 'articles',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.image_url', 'https://asset.kompas.com/crops/highres-1200x675.jpg');
});

test('reference scrape endpoint caches identical URLs without scraping twice', function () {
    app()->instance(
        UrlSafetyGuard::class,
        new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']),
    );

    $calls = 0;

    Http::fake([
        'https://www.kompas.com/read/cached' => function () use (&$calls) {
            $calls++;

            return Http::response(
                '<html><head><title>Judul Artikel</title><meta property="og:site_name" content="Kompas.com"><meta property="og:description" content="Isi ringkasan artikel lengkap untuk uji cache."><meta property="og:image" content="https://asset.kompas.com/photo.jpg"></head><body><article><p>Isi ringkasan artikel lengkap untuk uji cache.</p></article></body></html>',
                200,
            );
        },
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/references/scrape', ['url' => 'https://www.kompas.com/read/cached'])
        ->assertOk()
        ->assertJsonPath('data.url', 'https://www.kompas.com/read/cached');

    $this->actingAs($user)
        ->postJson('/api/v1/references/scrape', ['url' => 'https://www.kompas.com/read/cached'])
        ->assertOk()
        ->assertJsonPath('data.url', 'https://www.kompas.com/read/cached');

    expect($calls)->toBe(1);
});
