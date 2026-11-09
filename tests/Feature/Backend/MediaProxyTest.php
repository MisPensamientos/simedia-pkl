<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('the proxy hands back an external picture from this origin', function () {
    Storage::fake('public');
    Http::fake(['93.184.216.34/*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/proxy', ['url' => 'https://93.184.216.34/photo.png'])
        ->assertCreated();

    $url = (string) $response->json('data.url');

    // Same origin as the app: a cross-origin picture taints the export canvas, and a tainted canvas
    // cannot become the PNG that Instagram receives.
    expect($url)->toStartWith(Storage::disk('public')->url('media/'))
        ->and(Storage::disk('public')->exists(str_replace(Storage::disk('public')->url(''), '', $url)))->toBeTrue();
});

test('the proxy refuses a non-image and a non-http target', function () {
    Storage::fake('public');
    Http::fake(['93.184.216.34/*' => Http::response('<html>', 200, ['Content-Type' => 'text/html'])]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/media/proxy', ['url' => 'https://93.184.216.34/page.html'])
        ->assertStatus(422);

    // Reaching for an internal host is the classic SSRF: the endpoint is for public pictures only.
    $this->actingAs($user)
        ->postJson('/api/v1/media/proxy', ['url' => 'http://127.0.0.1/service.png'])
        ->assertStatus(422);
});

test('a picture already on the media disk is answered as a path on this origin', function () {
    Storage::fake('public');
    Http::fake();

    // The disk's own URL, which is what the upload endpoint hands the page. `filesystems.disks` is
    // what `Storage::disk()` reads; the top-level `filesystems.media_disk` only names the disk.
    config([
        'filesystems.media_disk' => 'local-media',
        'filesystems.disks.local-media' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => 'https://media.example.test/storage',
            'visibility' => 'public',
        ],
    ]);
    $url = 'https://media.example.test/storage/media/01ABC/photo.jpg';

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/proxy', ['url' => $url])
        ->assertCreated()
        ->assertJsonPath('data.url', '/storage/media/01ABC/photo.jpg');

    // Nothing was fetched: the own disk is not reached over the network.
    Http::assertNothingSent();
});

test('a proxied picture is answered as a path on this origin', function () {
    Storage::fake('public');
    Http::fake(['93.184.216.34/*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/proxy', ['url' => 'https://93.184.216.34/photo.png'])
        ->assertCreated();

    // A host-based URL would be cross-origin in the browser, so the canvas could not read it and
    // the export failed with a CORS error. The path is same-origin by construction.
    expect((string) $response->json('data.url'))->toStartWith('/storage/');
});
