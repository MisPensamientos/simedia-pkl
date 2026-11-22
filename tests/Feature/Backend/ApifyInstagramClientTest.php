<?php

use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Instagram\PostNormalizer;
use Illuminate\Support\Facades\Http;

test('the client sends hashtag urls and returns the dataset items', function () {
    Http::fake(['api.apify.com/*' => Http::response([['shortCode' => 'A'], ['shortCode' => 'B']])]);
    config(['services.apify.token' => 'test-token']);

    $items = app(ApifyInstagramClient::class)->fetchPosts(['#aceh']);

    expect($items)->toHaveCount(2);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'apify~instagram-scraper')
        && str_contains($request->url(), 'run-sync-get-dataset-items')
        && $request['directUrls'] === ['https://www.instagram.com/explore/tags/aceh/']
        && $request['resultsType'] === 'posts'
        // Ten per hashtag: a round spends less credit and the rounds top up only when needed.
        && $request['resultsLimit'] === 10);
});

test('a missing token fails instead of calling out', function () {
    Http::fake();
    config(['services.apify.token' => null]);

    expect(fn () => app(ApifyInstagramClient::class)->fetchPosts(['#aceh']))
        ->toThrow(RuntimeException::class);

    Http::assertNothingSent();
});

test('a provider error never leaks the token into its message', function () {
    Http::fake(['api.apify.com/*' => Http::response(['error' => ['type' => 'forbidden']], 403)]);
    config(['services.apify.token' => 'super-secret-token']);

    try {
        app(ApifyInstagramClient::class)->fetchPosts(['#aceh']);
        $this->fail('The client answered instead of failing.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->not->toContain('super-secret-token');
    }
});

test('the normalizer drops reels, empty captions, and duplicates', function () {
    $items = [
        ['shortCode' => 'A', 'type' => 'Image', 'caption' => 'Pasar di Banda Aceh', 'likesCount' => 5, 'commentsCount' => 1, 'timestamp' => '2026-11-01T00:00:00Z', 'displayUrl' => 'https://cdn.test/a.jpg'],
        ['shortCode' => 'A', 'type' => 'Image', 'caption' => 'Pasar di Banda Aceh', 'likesCount' => 5, 'commentsCount' => 1, 'timestamp' => '2026-11-01T00:00:00Z'],
        ['shortCode' => 'B', 'type' => 'Video', 'caption' => 'Video aceh', 'timestamp' => '2026-11-01T00:00:00Z'],
        ['shortCode' => 'C', 'type' => 'Image', 'caption' => '🔥🔥', 'timestamp' => '2026-11-01T00:00:00Z'],
    ];

    $normalized = app(PostNormalizer::class)->normalize($items);

    expect($normalized)->toHaveCount(1)
        ->and($normalized[0]['short_code'])->toBe('A')
        ->and($normalized[0]['likes'])->toBe(5);
});

test('a carousel keeps its children as slide images', function () {
    $items = [[
        'shortCode' => 'S', 'type' => 'Sidecar', 'caption' => 'Tiga gambar dari Aceh',
        'likesCount' => 1, 'commentsCount' => 0, 'timestamp' => '2026-11-01T00:00:00Z',
        'displayUrl' => 'https://cdn.test/cover.jpg',
        'childPosts' => [
            ['displayUrl' => 'https://cdn.test/1.jpg'],
            ['displayUrl' => 'https://cdn.test/2.jpg'],
            ['displayUrl' => 'https://cdn.test/3.jpg'],
        ],
    ]];

    $post = app(PostNormalizer::class)->normalize($items)[0];

    expect($post['type'])->toBe('Carousel')
        ->and($post['slide_count'])->toBe(3)
        ->and($post['image_urls'])->toBe(['https://cdn.test/1.jpg', 'https://cdn.test/2.jpg', 'https://cdn.test/3.jpg']);
});

test('the keyword search calls the chosen actor and maps its schema', function () {
    Http::fake(['api.apify.com/*' => Http::response([
        [
            'shortCode' => 'K1',
            'caption' => 'Banjir besar di kalteng',
            'timestamp' => '2026-11-16T00:00:00.000Z',
            'likesCount' => 10,
            'commentsCount' => 2,
            'ownerUsername' => 'warta',
            'type' => 'Sidecar',
            'hashtags' => ['kalteng', 'banjir'],
            'displayUrl' => 'https://cdn.test/1.jpg',
        ],
        ['_type' => 'summary', 'posts_delivered' => 1],
        ['_type' => 'error', 'message' => 'ignored'],
    ])]);
    config([
        'services.apify.token' => 'test-token',
        'services.apify.keyword_actor' => 'themineworks~instagram-keyword-posts-scraper',
    ]);

    $items = app(ApifyInstagramClient::class)->searchPosts('kalteng', 25);

    expect($items)->toHaveCount(1)
        ->and($items[0]['shortCode'])->toBe('K1')
        ->and($items[0]['ownerUsername'])->toBe('warta')
        ->and($items[0]['type'])->toBe('Sidecar')
        ->and($items[0]['hashtags'])->toBe(['#kalteng', '#banjir'])
        ->and($items[0]['displayUrl'])->toBe('https://cdn.test/1.jpg');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'themineworks~instagram-keyword-posts-scraper')
        && $request['keywords'] === ['kalteng']
        && $request['maxPostsPerKeyword'] === 25
        && $request['includeRelatedKeywords'] === false
        && $request['googleFallback'] === false
        && $request['newerThan'] === '30 days');
});

test('a response with no post rows is reported instead of stored', function () {
    Http::fake(['api.apify.com/*' => Http::response([
        ['_type' => 'summary'],
        ['_type' => 'error', 'message' => 'no keyword'],
    ])]);
    config(['services.apify.token' => 'test-token', 'services.apify.keyword_actor' => 'themineworks~instagram-keyword-posts-scraper']);

    expect(fn () => app(ApifyInstagramClient::class)->searchPosts('kalteng'))
        ->toThrow(RuntimeException::class, 'returned no posts');
});

test('the keyword actor is optional and says so when it is missing', function () {
    Http::fake();
    config(['services.apify.token' => 'test-token', 'services.apify.keyword_actor' => null]);

    expect(fn () => app(ApifyInstagramClient::class)->searchPosts('kalteng'))
        ->toThrow(RuntimeException::class, 'Keyword search is not configured on this server.');

    Http::assertNothingSent();
});

test('the keyword token never appears in the failure', function () {
    Http::fake(['api.apify.com/*' => Http::response(['error' => ['type' => 'forbidden']], 403)]);
    config(['services.apify.token' => 'super-secret-keyword-token', 'services.apify.keyword_actor' => 'themineworks~instagram-keyword-posts-scraper']);

    try {
        app(ApifyInstagramClient::class)->searchPosts('kalteng');
        $this->fail('The refused call did not throw.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->not->toContain('super-secret-keyword-token');
    }
});

test('the normalizer accepts a Reels alias and snake-case video field', function () {
    $items = [[
        'shortCode' => 'REEL-ALIAS',
        'type' => 'Reels',
        'caption' => 'Warga Banda Aceh menyusuri pantai.',
        'timestamp' => '2026-11-18T00:00:00Z',
        'video_url' => 'https://cdn.test/reel.mp4',
        'images' => ['https://cdn.test/reel-cover.jpg'],
        'ownerUsername' => 'aceh.newsroom',
    ]];

    $post = app(PostNormalizer::class)->normalize($items, includeVideo: true)[0];

    expect($post['type'])->toBe('Video')
        ->and($post['video_url'])->toBe('https://cdn.test/reel.mp4')
        ->and($post['image_urls'])->toBe(['https://cdn.test/reel-cover.jpg']);
});

test('the normalizer drops a Reel without a video URL', function () {
    $items = [[
        'shortCode' => 'REEL-NO-VIDEO',
        'type' => 'Video',
        'caption' => 'Warga Banda Aceh menyusuri pantai.',
        'timestamp' => '2026-11-18T00:00:00Z',
        'displayUrl' => 'https://cdn.test/reel-cover.jpg',
        'videoUrl' => null,
    ]];

    expect(app(PostNormalizer::class)->normalize($items, includeVideo: true, requireVideo: true))->toBeEmpty();
});

test('fetchPostByUrl normalizes a single instagram post and returns its first item', function () {
    Http::fake(['api.apify.com/*' => Http::response([
        ['shortCode' => 'Df9xLacTj0T', 'ownerUsername' => 'sample.news', 'caption' => 'Full caption'],
    ])]);
    config(['services.apify.token' => 'test-token']);

    $item = app(ApifyInstagramClient::class)->fetchPostByUrl(
        'https://www.instagram.com/p/Df9xLacTj0T/?utm_source=ig_web_copy_link'
    );

    expect($item)->not->toBeNull()
        ->and($item['caption'])->toBe('Full caption');
    Http::assertSent(fn ($request) => $request['directUrls'] === ['https://www.instagram.com/p/Df9xLacTj0T/']
        && $request['resultsType'] === 'posts'
        && $request['resultsLimit'] === 1
        && $request['addParentData'] === false);
});

test('fetchPostByUrl fails cleanly without a token or on a provider error', function () {
    Http::fake();
    config(['services.apify.token' => null]);

    expect(fn () => app(ApifyInstagramClient::class)->fetchPostByUrl('https://www.instagram.com/p/abc/'))
        ->toThrow(RuntimeException::class);
    Http::assertNothingSent();

    config(['services.apify.token' => 'test-token']);
    Http::fake(['api.apify.com/*' => Http::response(['error' => ['type' => 'forbidden']], 403)]);

    expect(fn () => app(ApifyInstagramClient::class)->fetchPostByUrl('https://www.instagram.com/p/abc/'))
        ->toThrow(RuntimeException::class);
});
