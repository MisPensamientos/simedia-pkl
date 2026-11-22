<?php

use App\Enums\NewsScope;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

test('the news endpoint returns one edition newest first', function () {
    $user = User::factory()->create();

    NewsItem::factory()->create(['title' => 'Older', 'published_at' => now()->subDays(2)]);
    NewsItem::factory()->create(['title' => 'Newer', 'published_at' => now()]);
    NewsItem::factory()->local('loc-jakarta')->create(['title' => 'Jakarta only']);

    $this->actingAs($user)
        ->getJson('/api/v1/news?scope=national')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Newer')
        ->assertJsonPath('data.1.title', 'Older');
});

test('the news endpoint filters by location', function () {
    $user = User::factory()->create();

    NewsItem::factory()->local('loc-jakarta')->create(['title' => 'Jakarta']);

    $this->actingAs($user)
        ->getJson('/api/v1/news?scope=local&location_id=loc-jakarta')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Jakarta');
});

test('the news endpoint rejects a limit outside its range', function () {
    $user = User::factory()->create();
    NewsItem::factory()->count(60)->create();

    // Rejected rather than silently clamped: a caller asking for 500 should learn it did not get it.
    $this->actingAs($user)->getJson('/api/v1/news?limit=500')->assertStatus(422);
    $this->actingAs($user)->getJson('/api/v1/news?limit=-1')->assertStatus(422);

    $this->actingAs($user)->getJson('/api/v1/news?limit=50')
        ->assertOk()
        ->assertJsonCount(50, 'data');
});

test('the news endpoint needs a signed in user', function () {
    $this->getJson('/api/v1/news')->assertUnauthorized();
});

test('the create page receives the news rows as props', function () {
    $user = User::factory()->create();

    NewsItem::factory()->create([
        'title' => 'Harbour market at first light',
        'source' => 'Kompas',
        'url' => 'https://regional.kompas.com/read/2026/10/25/harbour',
        'scope' => NewsScope::National,
    ]);

    $this->actingAs($user)->getJson('/api/v1/create-data')
        ->assertOk()
        ->assertJsonCount(1, 'data.news')
        ->assertJsonPath('data.news.0.title', 'Harbour market at first light')
        ->assertJsonPath('data.news.0.source', 'Kompas')
        ->assertJsonPath('data.news.0.imageUrl', null);
});

test('a signed-in operator can refresh their own editions', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Kalimantan Selatan']);

    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response(
            '<?xml version="1.0"?><rss version="2.0"><channel>'
            .'<item><title>Kalsel banjir</title><link>https://www.antaranews.com/berita/9001/a</link>'
            .'<pubDate>Wed, 04 Nov 2026 09:00:00 +0700</pubDate><description></description></item>'
            .'</channel></rss>'
        ),
        'https://www.cnnindonesia.com/rss' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>'),
        'https://www.cnbcindonesia.com/rss' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>'),
        'https://kalsel.antaranews.com/rss/terkini.xml' => Http::response(
            '<?xml version="1.0"?><rss version="2.0"><channel>'
            .'<item><title>Batola tetapkan karhutla</title><link>https://kalsel.antaranews.com/berita/9002/b</link>'
            .'<pubDate>'.now()->subHour()->format('D, d M Y H:i:s O').'</pubDate><description></description></item>'
            .'</channel></rss>'
        ),
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/news/refresh')
        ->assertOk()
        ->assertJsonPath('data.stored', 2);

    expect(NewsItem::query()->where('scope', 'local')->count())->toBe(1)
        ->and(NewsItem::query()->where('scope', 'national')->count())->toBe(1);
});

test('refreshing is limited to the editions the caller publishes from', function () {
    $mine = User::factory()->create();
    InstagramAccount::factory()->for($mine)->create(['location' => 'Kalimantan Selatan']);

    Http::fake();

    $this->actingAs($mine)->postJson('/api/v1/news/refresh')->assertOk();

    // A user with no province never pulls the national wire, and never another user's province.
    $other = User::factory()->create();

    $this->actingAs($other)->postJson('/api/v1/news/refresh')->assertOk();

    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'sumbar.antaranews.com'));
});

test('an unauthenticated caller cannot refresh', function () {
    $this->postJson('/api/v1/news/refresh')->assertUnauthorized();
});

test('a national news refresh does not refresh a local edition', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'DKI Jakarta']);

    $items = '';
    for ($i = 1; $i <= 20; $i++) {
        $items .= '<item><title>Nasional '.$i.'</title>'
            .'<link>https://www.antaranews.com/berita/'.(9000 + $i).'/a'.$i.'</link>'
            .'<pubDate>Thu, 12 Nov 2026 0'.(9 - ($i % 9)).':00:00 +0700</pubDate></item>';
    }

    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response(
            '<?xml version="1.0"?><rss version="2.0"><channel>'.$items.'</channel></rss>'
        ),
        'https://www.cnnindonesia.com/rss' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>'),
        'https://www.cnbcindonesia.com/rss' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>'),
        'https://www.antaranews.com/rss/metro.xml' => Http::response(
            '<?xml version="1.0"?><rss version="2.0"><channel><item>'
            .'<title>Kartu Jakarta</title><link>https://www.antaranews.com/berita/9999/jakarta</link>'
            .'<pubDate>Thu, 12 Nov 2026 09:00:00 +0700</pubDate></item></channel></rss>'
        ),
    ]);

    $this->actingAs($user)->postJson('/api/v1/news/refresh', ['scope' => 'national'])
        ->assertOk()
        ->assertJsonPath('data.created', 20);

    expect(NewsItem::query()->where('scope', 'national')->count())->toBe(20)
        ->and(NewsItem::query()->where('scope', 'local')->count())->toBe(0);
});

test('create-data keeps twenty national and twenty per connected province', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Jawa Barat']);
    InstagramAccount::factory()->for($user)->create(['location' => 'Kalimantan Selatan']);

    NewsItem::factory()->count(25)->create();
    NewsItem::factory()->count(25)->local('id-jawa-barat')->create();
    NewsItem::factory()->count(25)->local('id-kalimantan-selatan')->create();
    NewsItem::factory()->count(25)->local('id-bali')->create();

    $news = collect($this->actingAs($user)->getJson('/api/v1/create-data')
        ->assertOk()
        ->json('data.news'));

    expect($news->where('scope', 'national'))->toHaveCount(20)
        ->and($news->where('locationId', 'id-jawa-barat'))->toHaveCount(20)
        ->and($news->where('locationId', 'id-kalimantan-selatan'))->toHaveCount(20)
        ->and($news->where('locationId', 'id-bali'))->toHaveCount(0)
        ->and($news)->toHaveCount(60);
});
