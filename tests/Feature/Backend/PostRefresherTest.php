<?php

use App\Jobs\RehostInstagramPostVideosJob;
use App\Models\InstagramPost;
use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Instagram\PostClassifier;
use App\Services\Instagram\PostImageStore;
use App\Services\Instagram\PostNormalizer;
use App\Services\Instagram\PostRefresher;
use App\Services\Instagram\PostVideoStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Fifteen posts from Aceh, each with more engagement than the one before it.
 *
 * @return list<array<string, mixed>>
 */
function fakeApifyItems(int $count): array
{
    $items = [];

    for ($index = 0; $index < $count; $index++) {
        $items[] = [
            'shortCode' => 'POST-'.$index,
            'type' => 'Image',
            'caption' => 'Warga Banda Aceh membersihkan pantai, edisi '.$index,
            'likesCount' => $index * 100,
            'commentsCount' => $index,
            'timestamp' => now()->subDays($index)->toIso8601String(),
            'displayUrl' => 'https://cdn.test/'.$index.'.jpg',
            'hashtags' => ['#aceh'],
            'ownerUsername' => 'aceh.newsroom',
        ];
    }

    return $items;
}

test('the best twenty posts replace the province rows', function () {
    InstagramPost::factory()->count(3)->create(['location' => 'Aceh']);

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->andReturn(fakeApifyItems(25)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andReturn(array_column(fakeApifyItems(25), 'shortCode')));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    $result = app(PostRefresher::class)->refresh('Aceh', force: true);

    expect($result['stored'])->toBe(20)
        ->and($result['warning'])->toBeNull()
        ->and(InstagramPost::where('location', 'Aceh')->count())->toBe(20)
        ->and(InstagramPost::where('short_code', 'POST-24')->exists())->toBeTrue()
        ->and(InstagramPost::where('short_code', 'POST-4')->exists())->toBeFalse();
});

test('a video post is stored as a Reels reference with its video URL', function () {
    $video = [[
        'shortCode' => 'REEL-1',
        'type' => 'Video',
        'caption' => 'Warga Banda Aceh menyusuri pantai.',
        'likesCount' => 10,
        'commentsCount' => 2,
        'timestamp' => now()->subDay()->toIso8601String(),
        'displayUrl' => 'https://cdn.test/reel-cover.jpg',
        'videoUrl' => 'https://cdn.test/reel.mp4',
        'hashtags' => ['#aceh'],
        'ownerUsername' => 'aceh.newsroom',
    ]];

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->andReturn($video));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andReturn(['REEL-1']));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([['https://cdn.test/reel-cover.jpg']]));
    $this->mock(PostVideoStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturnUsing(
        static fn (array $urls): array => array_fill_keys(array_keys($urls), 'https://app.test/storage/media/instagram/reels/reel.mp4'),
    ));

    app(PostRefresher::class)->refresh('Aceh', force: true);

    $post = InstagramPost::where('short_code', 'REEL-1')->firstOrFail();

    expect($post->type)->toBe('Reels')
        ->and($post->video_url)->toBe('https://app.test/storage/media/instagram/reels/reel.mp4')
        ->and($post->image_urls)->toBe(['https://cdn.test/reel-cover.jpg']);
});

test('reels video rehosting is dispatched asynchronously so refresh does not block on video downloads', function () {
    Queue::fake();

    $video = [[
        'shortCode' => 'REEL-ASYNC',
        'type' => 'Video',
        'caption' => 'Warga Banda Aceh menyusuri pantai.',
        'likesCount' => 10,
        'commentsCount' => 2,
        'timestamp' => now()->subDay()->toIso8601String(),
        'displayUrl' => 'https://cdn.test/reel-cover.jpg',
        'videoUrl' => 'https://cdn.test/reel.mp4',
        'hashtags' => ['#aceh'],
        'ownerUsername' => 'aceh.newsroom',
    ]];

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->andReturn($video));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andReturn(['REEL-ASYNC']));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([['https://cdn.test/reel-cover.jpg']]));
    $this->mock(PostVideoStore::class, fn ($mock) => $mock->shouldNotReceive('downloadMany'));

    app(PostRefresher::class)->refresh('Aceh', force: true);

    $post = InstagramPost::where('short_code', 'REEL-ASYNC')->firstOrFail();

    expect($post->type)->toBe('Reels')
        ->and($post->video_url)->toBe('https://cdn.test/reel.mp4');

    Queue::assertPushed(RehostInstagramPostVideosJob::class, fn (RehostInstagramPostVideosJob $job): bool => $job->videoUrls === [(int) $post->id => 'https://cdn.test/reel.mp4']);
});

test('a refused classification still fills the quota and says so', function () {
    InstagramPost::factory()->count(3)->create(['location' => 'Aceh']);

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->andReturn(fakeApifyItems(5)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andThrow(new RuntimeException('bad answer')));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    $result = app(PostRefresher::class)->refresh('Aceh', force: true);

    // Five posts were found and five are stored: the picker gets what the search saw, and the
    // warning names why the classifier had no say.
    expect($result['stored'])->toBe(5)
        ->and($result['warning'])->toContain('classifier')
        ->and(InstagramPost::where('location', 'Aceh')->count())->toBe(5);
});

test('classifier picks are stamped usable and the rest are not recommended', function () {
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->once()->andReturn(fakeRoundItems(1, 10)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->once()->andReturn(['R1-0', 'R1-1', 'R1-2']));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    $result = app(PostRefresher::class)->refresh('Aceh', force: true);

    expect($result['stored'])->toBe(10)
        ->and(InstagramPost::where('location', 'Aceh')->where('usable', true)->count())->toBe(3)
        ->and(InstagramPost::where('location', 'Aceh')->where('usable', false)->count())->toBe(7);
});

test('an empty search keeps the old rows', function () {
    InstagramPost::factory()->count(3)->create(['location' => 'Aceh']);

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->andReturn([]));

    $result = app(PostRefresher::class)->refresh('Aceh', force: true);

    expect($result['stored'])->toBe(0)
        ->and($result['warning'])->not->toBeNull()
        ->and(InstagramPost::where('location', 'Aceh')->count())->toBe(3);
});

test('posts that never name the province are dropped before the model sees them', function () {
    InstagramPost::factory()->count(2)->create(['location' => 'Aceh']);

    $foreign = array_map(function (array $item): array {
        $item['caption'] = 'Diskon besar di Jakarta';
        $item['hashtags'] = ['#jakarta'];

        return $item;
    }, fakeApifyItems(4));

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->andReturn($foreign));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldNotReceive('keep'));

    $result = app(PostRefresher::class)->refresh('Aceh', force: true);

    expect($result['stored'])->toBe(0)
        ->and($result['warning'])->not->toBeNull()
        ->and(InstagramPost::where('location', 'Aceh')->count())->toBe(2);
});

test('a province with no catalogue entry is refused', function () {
    expect(app(PostRefresher::class)->refresh('Atlantis')['warning'])->not->toBeNull();
});

/**
 * A round's own posts: codes are unique per round so five rounds can be told apart.
 *
 * @return list<array<string, mixed>>
 */
function fakeRoundItems(int $round, int $count, int $likesBase = 100): array
{
    $items = [];

    for ($index = 0; $index < $count; $index++) {
        $items[] = [
            'shortCode' => 'R'.$round.'-'.$index,
            'type' => 'Image',
            'caption' => 'Warga Banda Aceh membersihkan pantai, putaran '.$round.' edisi '.$index,
            'likesCount' => $likesBase + ($round * 10) + $index,
            'commentsCount' => 0,
            'timestamp' => now()->subDays($index)->toIso8601String(),
            'displayUrl' => 'https://cdn.test/'.$round.'-'.$index.'.jpg',
            'hashtags' => ['#aceh'],
            'ownerUsername' => 'aceh.newsroom',
        ];
    }

    return $items;
}

test('rounds stop as soon as the quota is met', function () {
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->once()->andReturn(fakeRoundItems(1, 22)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->once()->andReturn(array_column(fakeRoundItems(1, 22), 'shortCode')));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    $result = app(PostRefresher::class)->refresh('Aceh', force: true);

    expect($result['stored'])->toBe(20)
        ->and($result['warning'])->toBeNull();
});

test('a single round is the ceiling even when the quota is short', function () {
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->once()->andReturn(fakeRoundItems(1, 4)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->once()->andReturnUsing(
        static fn (array $posts): array => array_column($posts, 'short_code'),
    ));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    expect(app(PostRefresher::class)->refresh('Aceh', force: true)['stored'])->toBe(4);
});

test('classifier only labels the top twenty by engagement without dropping posts', function () {
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->once()->andReturn(fakeRoundItems(1, 24)));
    // The classifier only sees the 20 selected posts and rejecting all of them still stores all 20 as usable=false.
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')
        ->once()
        ->withArgs(static fn (array $posts): bool => count($posts) === 20)
        ->andReturn([]));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    $result = app(PostRefresher::class)->refresh('Aceh', force: true);

    expect($result['stored'])->toBe(20)
        ->and($result['warning'])->toBeNull()
        ->and(InstagramPost::where('location', 'Aceh')->where('usable', false)->count())->toBe(20);
});

test('the fill-up never invents posts when fewer were found', function () {
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->andReturn(fakeRoundItems(1, 2)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andReturn([]));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    expect(app(PostRefresher::class)->refresh('Aceh', force: true)['stored'])->toBe(2);
});

test('the full carousel is kept so the cover and its other slides survive', function () {
    // The first picture is reused as the cover and the rest are drawn, so the stored list has to
    // hold every slide the post had, not just the first.
    $items = [[
        'shortCode' => 'C1',
        'type' => 'Sidecar',
        'caption' => 'Tiga gambar dari Banda Aceh',
        'likesCount' => 1,
        'commentsCount' => 0,
        'timestamp' => '2026-11-01T00:00:00Z',
        'displayUrl' => 'https://cdn.test/1.jpg',
        'hashtags' => ['#aceh'],
        'childPosts' => [
            ['displayUrl' => 'https://cdn.test/1.jpg'],
            ['displayUrl' => 'https://cdn.test/2.jpg'],
            ['displayUrl' => 'https://cdn.test/3.jpg'],
        ],
    ]];

    $post = app(PostNormalizer::class)->normalize($items)[0];

    expect($post['image_urls'])->toHaveCount(3)
        ->and($post['slide_count'])->toBe(3);
});

test('a province whose rows are still fresh costs no Apify call', function () {
    InstagramPost::factory()->count(4)->create(['location' => 'Aceh', 'synced_at' => now()->subHour()]);

    // The client is never asked: Apify bills per search, so a second press inside the window has to
    // come from the rows already stored.
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldNotReceive('fetchPosts'));

    $result = app(PostRefresher::class)->refresh('Aceh');

    expect($result['stored'])->toBe(4)
        ->and($result['warning'])->toContain('Apify was not called')
        ->and(InstagramPost::where('location', 'Aceh')->count())->toBe(4);
});

test('stale rows are refetched without being asked to force', function () {
    InstagramPost::factory()->count(3)->create([
        'location' => 'Aceh',
        'synced_at' => now()->subHours(PostRefresher::FRESH_HOURS + 1),
    ]);

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->once()->andReturn(fakeApifyItems(22)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andReturn(array_column(fakeApifyItems(22), 'shortCode')));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    expect(app(PostRefresher::class)->refresh('Aceh')['stored'])->toBe(20);
});

test('forcing refresh spends the call even inside the freshness window', function () {
    InstagramPost::factory()->count(3)->create(['location' => 'Aceh', 'synced_at' => now()]);

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->once()->andReturn(fakeApifyItems(22)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andReturn(array_column(fakeApifyItems(22), 'shortCode')));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    expect(app(PostRefresher::class)->refresh('Aceh', force: true)['stored'])->toBe(20);
});

test('an empty province is never treated as fresh', function () {
    // No rows means the first refresh is exactly what the picker is waiting for; a cached empty
    // answer would leave the operator looking at nothing.
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('fetchPosts')->once()->andReturn(fakeApifyItems(22)));
    $this->mock(PostClassifier::class, fn ($mock) => $mock->shouldReceive('keep')->andReturn(array_column(fakeApifyItems(22), 'shortCode')));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));

    expect(app(PostRefresher::class)->refresh('Aceh')['stored'])->toBe(20);
});
