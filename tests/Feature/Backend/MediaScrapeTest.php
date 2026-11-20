<?php

use App\Models\User;
use App\Services\Media\UrlSafetyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

uses(RefreshDatabase::class);

function bindPublicMediaGuard(): void
{
    app()->instance(UrlSafetyGuard::class, new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']));
}

test('scrape requires authentication', function () {
    $this->postJson('/api/v1/media/scrape', ['url' => 'https://example.com/photo.jpg'])
        ->assertUnauthorized();
});

test('scrape rejects invalid and private URLs', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/media/scrape', ['url' => 'http://127.0.0.1/secret'])
        ->assertStatus(422);
});

test('a direct image URL returns the direct driver', function () {
    bindPublicMediaGuard();
    Http::fake([
        'https://example.com/photo.jpg' => Http::response('', 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => '500000',
        ]),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/scrape', ['url' => 'https://example.com/photo.jpg'])
        ->assertOk()
        ->assertJsonPath('data.driver', 'direct')
        ->assertJsonPath('data.items.0.kind', 'image')
        ->assertJsonPath('data.items.0.import_mode', 'http');
});

test('a news article returns HTML media candidates', function () {
    bindPublicMediaGuard();
    Http::fake([
        'https://example.com/story' => Http::response(<<<'HTML'
            <html><head><meta property="og:image" content="https://example.com/hero.jpg"></head>
            <body><img src="/inline.jpg" width="640" height="480"></body></html>
            HTML, 200, ['Content-Type' => 'text/html']),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/scrape', ['url' => 'https://example.com/story'])
        ->assertOk()
        ->assertJsonPath('data.driver', 'html')
        ->assertJsonCount(2, 'data.items');
});

test('a social URL is sent to yt-dlp', function () {
    bindPublicMediaGuard();
    Http::preventStrayRequests();
    Process::fake([
        '*' => Process::result(json_encode([
            'webpage_url' => 'https://www.youtube.com/watch?v=abc',
            'duration' => 45,
            'width' => 720,
            'height' => 1280,
            'thumbnail' => 'https://cdn.example.com/thumb.jpg',
        ])),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/scrape', ['url' => 'https://www.youtube.com/watch?v=abc'])
        ->assertOk()
        ->assertJsonPath('data.driver', 'yt-dlp')
        ->assertJsonPath('data.items.0.kind', 'video')
        ->assertJsonPath('data.items.1.kind', 'image');
});

test('a page without media returns an empty list', function () {
    bindPublicMediaGuard();
    Http::fake([
        'https://example.com/empty' => Http::response('<html><body><p>No media</p></body></html>', 200, [
            'Content-Type' => 'text/html',
        ]),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/scrape', ['url' => 'https://example.com/empty'])
        ->assertOk()
        ->assertJsonPath('data.items', []);
});

test('a google imgres URL is unwrapped to the original image', function () {
    bindPublicMediaGuard();
    Http::preventStrayRequests();
    Http::fake([
        'https://cdn.example.com/cover.jpg' => Http::response('', 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => '500000',
        ]),
    ]);

    $googleUrl = 'https://www.google.com/imgres?q=test&imgurl=https%3A%2F%2Fcdn.example.com%2Fcover.jpg';

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/scrape', ['url' => $googleUrl])
        ->assertOk()
        ->assertJsonPath('data.source_url', $googleUrl)
        ->assertJsonPath('data.driver', 'direct')
        ->assertJsonPath('data.items.0.url', 'https://cdn.example.com/cover.jpg');
});

test('a google imgres URL pointing at a private host is rejected', function () {
    bindPublicMediaGuard();
    Http::preventStrayRequests();

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/scrape', [
            'url' => 'https://www.google.com/imgres?imgurl=http%3A%2F%2F127.0.0.1%2Fsecret.jpg',
        ])
        ->assertStatus(422);
});
