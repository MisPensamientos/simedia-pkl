<?php

use App\Services\Instagram\PostVideoStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('a reel video is rehosted on the media disk', function () {
    Storage::fake('public');
    config(['filesystems.media_disk' => 'public']);

    Http::fake([
        'https://cdn.test/reel.mp4' => Http::response('fake-mp4-bytes', 200, ['Content-Type' => 'video/mp4']),
    ]);

    $stored = app(PostVideoStore::class)->downloadMany([7 => 'https://cdn.test/reel.mp4']);

    expect($stored)->toHaveKey(7)
        ->and($stored[7])->toContain('/storage/media/instagram/reels/');

    $path = ltrim(parse_url($stored[7], PHP_URL_PATH), '/storage/');
    Storage::disk('public')->assertExists($path);
});

test('a failed video download is not stored', function () {
    Http::fake([
        'https://cdn.test/reel.mp4' => Http::response('', 403),
    ]);

    expect(app(PostVideoStore::class)->downloadMany([0 => 'https://cdn.test/reel.mp4']))->toBe([]);
});
