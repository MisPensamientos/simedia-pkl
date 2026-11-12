<?php

use App\Services\Instagram\PostImageStore;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

test('images are stored locally and answered as disk urls', function () {
    $jpeg = file_get_contents(base_path('tests/Fixtures/pixel.jpg'));
    Http::fake(['cdn.test/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);

    $urls = app(PostImageStore::class)->download(['https://cdn.test/a.jpg']);

    expect($urls)->toHaveCount(1)
        ->and($urls[0])->toContain('/storage/media/instagram/');

    $path = ltrim(str_replace('/storage/', '', parse_url($urls[0], PHP_URL_PATH)), '/');
    Storage::disk('public')->assertExists($path);
});

test('a url that answers something else is skipped', function () {
    Http::fake(['cdn.test/*' => Http::response('<html>not an image</html>', 200, ['Content-Type' => 'text/html'])]);

    expect(app(PostImageStore::class)->download(['https://cdn.test/a.jpg']))->toBe([]);
});

test('a download failure never fails the post', function () {
    Http::fake(['cdn.test/*' => Http::response('', 500)]);

    expect(app(PostImageStore::class)->download(['https://cdn.test/a.jpg']))->toBe([]);
});

test('only https urls are downloaded, and at most five', function () {
    $jpeg = file_get_contents(base_path('tests/Fixtures/pixel.jpg'));
    Http::fake(['cdn.test/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);

    $urls = app(PostImageStore::class)->download([
        'http://cdn.test/insecure.jpg',
        'https://cdn.test/1.jpg', 'https://cdn.test/2.jpg', 'https://cdn.test/3.jpg',
        'https://cdn.test/4.jpg', 'https://cdn.test/5.jpg', 'https://cdn.test/6.jpg',
    ]);

    // The first five entries are considered, and the insecure one is skipped rather than fetched.
    expect($urls)->toHaveCount(4);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'insecure'));
});

test('several posts are downloaded together and keep their own pictures', function () {
    $jpeg = file_get_contents(base_path('tests/Fixtures/pixel.jpg'));

    Http::fake([
        'cdn.test/a.jpg' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
        'cdn.test/b.jpg' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
        'cdn.test/c.jpg' => Http::response('', 500),
        'cdn.test/d.jpg' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $stored = app(PostImageStore::class)->downloadMany([
        7 => ['https://cdn.test/a.jpg', 'https://cdn.test/b.jpg'],
        9 => ['https://cdn.test/c.jpg', 'https://cdn.test/d.jpg'],
    ]);

    // A failed picture is skipped by itself; the other pictures and the post keys survive.
    expect($stored[7])->toHaveCount(2)
        ->and($stored[9])->toHaveCount(1)
        ->and(array_keys($stored))->toBe([7, 9]);
});
