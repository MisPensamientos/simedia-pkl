<?php

use App\Jobs\GenerateContentBatchJob;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Media\UrlSafetyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->instance(UrlSafetyGuard::class, new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']));
});

test('reference scrape endpoint requires authentication', function () {
    $this->postJson('/api/v1/references/scrape', ['url' => 'https://example.test/article'])
        ->assertUnauthorized();
});

test('reference scrape extracts article metadata and local mirrored image', function () {
    Storage::fake('public');
    config(['filesystems.media_disk' => 'public']);

    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

    Http::fake([
        'https://example.test/berita' => Http::response(<<<'HTML'
            <html><head>
              <meta property="og:title" content="Kereta Api Kalimantan Masuk Tahap Baru">
              <meta property="og:description" content="Pembangunan jalur kereta api logistik di Kalimantan memasuki tahap persiapan.">
              <meta property="og:site_name" content="Kaltim News">
            </head><body>
              <article><figure><img data-src="https://cdn.example.test/kereta.png" /></figure></article>
            </body></html>
            HTML, 200, ['Content-Type' => 'text/html']),
        'https://cdn.example.test/kereta.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/references/scrape', ['url' => 'https://example.test/berita'])
        ->assertOk()
        ->assertJsonPath('data.source', 'Kaltim News')
        ->assertJsonPath('data.platform', 'web')
        ->assertJsonPath('data.url', 'https://example.test/berita')
        ->assertJson(fn ($json) => $json
            ->where('data.title', fn ($value) => is_string($value) && str_contains($value, 'Pembangunan jalur kereta api'))
            ->where('data.image_url', fn ($value) => is_string($value) && str_contains($value, '/storage/media/'))
            ->etc());
});

test('reference scrape rejects private URLs and anti-bot challenge pages', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/references/scrape', ['url' => 'http://127.0.0.1/secret'])
        ->assertStatus(422);

    Http::fake([
        'https://example.test/gate' => Http::response('<html><head><title>One moment, please...</title></head><body>One moment, please...</body></html>', 200),
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/references/scrape', ['url' => 'https://example.test/gate'])
        ->assertStatus(422);
});

test('batch endpoint accepts url reference_type for multiple connected accounts', function () {
    Queue::fake();
    $user = User::factory()->create();
    $first = InstagramAccount::factory()->for($user)->create(['status' => InstagramAccount::STATUS_CONNECTED]);
    $second = InstagramAccount::factory()->for($user)->create(['status' => InstagramAccount::STATUS_CONNECTED]);

    $shared = [
        'reference_label' => 'Kereta Api Kalimantan Masuk Tahap Baru',
        'reference_source' => 'Kaltim News',
        'reference_url' => 'https://example.test/berita',
        'reference_image' => 'https://example.test/storage/media/kereta.png',
        'reference_summary' => 'Pembangunan jalur kereta api logistik di Kalimantan memasuki tahap persiapan.',
    ];

    $this->actingAs($user)
        ->postJson('/api/v1/batches', [
            'reference_type' => 'url',
            'format' => 'Single Image',
            'assignments' => [
                ['account_id' => $first->id, ...$shared],
                ['account_id' => $second->id, ...$shared],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.total', 2);

    Queue::assertPushed(GenerateContentBatchJob::class);
});

test('reference scrape skips youtube video downloads while returning thumbnail and image_urls', function () {
    Storage::fake('public');
    config(['filesystems.media_disk' => 'public']);

    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

    Http::fake([
        'https://www.youtube.com/oembed*' => Http::response([
            'title' => 'Liputan Khusus Kalimantan',
            'author_name' => 'Kanal Berita',
            'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
        ]),
        'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg' => Http::response($png, 200, ['Content-Type' => 'image/png']),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/references/scrape', ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
        ->assertOk()
        ->assertJsonPath('data.platform', 'youtube')
        ->assertJsonPath('data.video_url', null)
        ->assertJsonCount(1, 'data.image_urls')
        ->assertJsonPath('data.media_items.0.type', 'image');
});
