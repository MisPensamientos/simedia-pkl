<?php

use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Models\User;
use App\Services\News\NewsRefresher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

/**
 * The refresh command writes what the publishers publish, normalised the way `narvia-v1` does.
 *
 * Every outbound call is faked: the command must be testable without the network, and the assertions
 * are about what lands in `news_items`, not about how a publisher formats its feed.
 *
 * The fakes are registered per test rather than in a `beforeEach`, because a second `Http::fake()`
 * in one test does not replace the first: the earlier pattern keeps winning, and a test that thinks
 * it replaced the feeds is quietly asserting against the old ones.
 */
function rss(string $items): string
{
    return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel>'.$items.'</channel></rss>';
}

function rssItem(string $title, string $link, string $date, string $description = ''): string
{
    return '<item><title>'.htmlspecialchars($title, ENT_XML1).'</title>'
        .'<link>'.htmlspecialchars($link, ENT_XML1).'</link>'
        .'<pubDate>'.$date.'</pubDate>'
        .'<description>'.htmlspecialchars($description, ENT_XML1).'</description></item>';
}

/** The default publisher set: two Antara items survive the cap, one CNN item, CNBC answers empty. */
function fakePublisherFeeds(): void
{
    $antara = '';
    $cnn = '';
    $cnbc = '';

    for ($i = 1; $i <= 4; $i++) {
        $antara .= rssItem(
            'Antara '.$i,
            'https://www.antaranews.com/berita/'.(5000 + $i).'/a'.$i,
            'Sun, 25 Oct 2026 0'.(9 - $i).':00:00 +0700',
            $i === 1 ? 'Ringkasan satu' : '',
        );
    }

    for ($i = 1; $i <= 3; $i++) {
        $cnn .= rssItem(
            'CNN '.$i,
            'https://www.cnnindonesia.com/nasional/202610250'.(4 - $i).'0000-20-'.$i.'/a'.$i,
            'Sun, 25 Oct 2026 0'.(5 - $i).':00:00 +0700',
        );
        $cnbc .= rssItem(
            'CNBC '.$i,
            'https://www.cnbcindonesia.com/news/202610250'.(4 - $i).'0000-'.$i.'-'.$i.'/a'.$i,
            'Sun, 25 Oct 2026 0'.(5 - $i).':30:00 +0700',
        );
    }

    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response(rss($antara)),
        'https://www.cnnindonesia.com/rss' => Http::response(rss($cnn)),
        'https://www.cnbcindonesia.com/rss' => Http::response(rss($cnbc)),
    ]);
}

test('the refresh stores normalised rows and writes nothing else', function () {
    fakePublisherFeeds();

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    expect(NewsItem::query()->count())->toBe(10)
        ->and(NewsItem::query()->where('source', 'Antara')->count())->toBe(4)
        ->and(NewsItem::query()->where('source', 'CNN Indonesia')->count())->toBe(3)
        ->and(NewsItem::query()->where('source', 'CNBC Indonesia')->count())->toBe(3);

    $first = NewsItem::query()->where('source', 'Antara')->orderByDesc('published_at')->first();

    expect($first->title)->toBe('Antara 1')
        ->and($first->url)->toBe('https://www.antaranews.com/berita/5001/a1')
        ->and($first->summary)->toBe('Ringkasan satu');
});

test('running the refresh twice updates the same rows instead of adding new ones', function () {
    fakePublisherFeeds();

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    $count = NewsItem::query()->count();

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    expect(NewsItem::query()->count())->toBe($count);
});

test('a dry run reports without writing', function () {
    fakePublisherFeeds();

    $this->artisan('news:refresh', ['--limit' => 10, '--dry-run' => true])->assertSuccessful();

    expect(NewsItem::query()->count())->toBe(0);
});

test('an unreachable publisher does not stop the refresh', function () {
    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response('', 500),
        'https://www.cnnindonesia.com/rss' => Http::response(rss(
            rssItem('CNN pertama', 'https://www.cnnindonesia.com/nasional/20261025050000-20-1/a', 'Sun, 25 Oct 2026 05:00:00 +0700')
        )),
        'https://www.cnbcindonesia.com/rss' => Http::response(rss('')),
    ]);

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    expect(NewsItem::query()->where('source', 'CNN Indonesia')->count())->toBe(1);
});

test('a feed host outside the allowlist is never fetched', function () {
    fakePublisherFeeds();

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    Http::assertNotSent(fn ($request) => ! str_contains($request->url(), 'antaranews.com')
        && ! str_contains($request->url(), 'cnnindonesia.com')
        && ! str_contains($request->url(), 'cnbcindonesia.com'));
});

test('the local edition follows the provinces the accounts publish from', function () {
    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response(rss(
            rssItem('Kemacetan di Jakarta pagi ini', 'https://www.antaranews.com/berita/5001/a', 'Sun, 25 Oct 2026 09:00:00 +0700')
            .rssItem('Harga cabai naik', 'https://www.antaranews.com/berita/5003/c', 'Sun, 25 Oct 2026 07:00:00 +0700')
        )),
        'https://www.cnnindonesia.com/rss' => Http::response(rss('')),
        'https://www.cnbcindonesia.com/rss' => Http::response(rss('')),
        // A local edition reads its own desk and nothing else, so the national wire is faked empty
        // of anything local and the two desks answer separately.
        'https://jabar.antaranews.com/rss/terkini.xml' => Http::response(rss(
            rssItem('Banjir di Bandung', 'https://jabar.antaranews.com/berita/6001/b', now()->subHour()->format('D, d M Y H:i:s O'))
        )),
    ]);

    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'DKI Jakarta']);
    InstagramAccount::factory()->for($user)->create(['location' => 'Jawa Barat']);

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    // The two accounts decide which local editions exist; their province ids are what a row stores.
    $jakarta = NewsItem::query()->where('scope', 'local')->where('location_id', 'id-dki-jakarta')->get();
    $bandung = NewsItem::query()->where('scope', 'local')->where('location_id', 'id-jawa-barat')->get();

    // DKI Jakarta has no Antara desk, so it gets no local edition rather than national news.
    expect($jakarta)->toBeEmpty()
        ->and($bandung->pluck('title')->all())->toBe(['Banjir di Bandung'])
        // National never borrows from a province's desk either.
        ->and(NewsItem::query()->where('scope', 'national')->pluck('title')->all())
        ->toEqualCanonicalizing(['Kemacetan di Jakarta pagi ini', 'Harga cabai naik'])
        // The Bandung story reaches only the local edition, never the national one.
        ->and(NewsItem::query()->where('url', 'https://jabar.antaranews.com/berita/6001/b')->count())->toBe(1);
});

test('an edition drops the rows that no longer qualify', function () {
    fakePublisherFeeds();

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    // A row from an earlier run that today's feed no longer produces — the leaky national-wire
    // stories a first keyword rule let through.
    NewsItem::query()->create([
        'scope' => 'national',
        'location_id' => null,
        'source' => 'Antara',
        'title' => 'Stale story',
        'summary' => '',
        'url' => 'https://www.antaranews.com/berita/9999/stale',
        'published_at' => now(),
        'category' => 'Nasional',
        'is_breaking' => false,
    ]);

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    expect(NewsItem::query()->where('title', 'Stale story')->exists())->toBeFalse();
});

test('a province desk keeps its stories even when the headline never names the province', function () {
    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response(rss('')),
        'https://www.cnnindonesia.com/rss' => Http::response(rss('')),
        'https://www.cnbcindonesia.com/rss' => Http::response(rss('')),
        // A provincial desk publishes the province, but its headlines name regencies and towns.
        'https://kalsel.antaranews.com/rss/terkini.xml' => Http::response(rss(
            rssItem('Batola tetapkan perpanjangan status tanggap darurat karhutla', 'https://kalsel.antaranews.com/berita/7001/a', now()->subHour()->format('D, d M Y H:i:s O'))
            .rssItem('Lapas Batulicin partisipasi meriahkan HUT Brimob', 'https://kalsel.antaranews.com/berita/7002/b', now()->subHours(2)->format('D, d M Y H:i:s O'))
        )),
    ]);

    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Kalimantan Selatan']);

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    // Before this, the keyword filter threw both away: neither headline contains "Kalsel" or
    // "Kalimantan Selatan", so an operator there saw one story instead of the province's news.
    expect(NewsItem::query()->where('scope', 'local')->count())->toBe(2);
});

test('a province nobody publishes from gets no local edition', function () {
    fakePublisherFeeds();

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    // No account carries a province, so only the national edition exists.
    expect(NewsItem::query()->where('scope', 'local')->count())->toBe(0)
        ->and(NewsItem::query()->where('scope', 'national')->count())->toBeGreaterThan(0);
});

test('an account province with no keywords gets no edition instead of every story', function () {
    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response(rss(
            rssItem('Harga cabai naik', 'https://www.antaranews.com/berita/5001/a', 'Sun, 25 Oct 2026 09:00:00 +0700')
        )),
        'https://www.cnnindonesia.com/rss' => Http::response(rss('')),
        'https://www.cnbcindonesia.com/rss' => Http::response(rss('')),
    ]);

    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Nowhere']);

    $this->artisan('news:refresh', ['--limit' => 10])->assertSuccessful();

    // An unknown province must not become a local edition that keeps everything.
    expect(NewsItem::query()->where('scope', 'local')->count())->toBe(0);
});

test('the news configuration carries seven publishers and ten items', function () {
    expect(config('news.sources'))->toHaveKeys([
        'Antara', 'CNN Indonesia', 'CNBC Indonesia', 'Kompas', 'Detik', 'Kumparan', 'Narasi TV',
    ])->and(config('news.limit'))->toBe(10)
        ->and(config('news.min_sources'))->toBe(2);
});

test('a short refresh keeps the previous national edition', function () {
    NewsItem::factory()->count(10)->create(['scope' => 'national', 'location_id' => null]);

    Http::fake([
        'https://www.antaranews.com/rss/terkini.xml' => Http::response(rss(
            rssItem('Antara 1', 'https://www.antaranews.com/berita/8001/a', 'Sun, 25 Oct 2026 09:00:00 +0700')
            .rssItem('Antara 2', 'https://www.antaranews.com/berita/8002/b', 'Sun, 25 Oct 2026 08:00:00 +0700')
        )),
        'https://www.cnnindonesia.com/rss' => Http::response(rss(
            rssItem('CNN 1', 'https://www.cnnindonesia.com/nasional/20261025050000-20-1/a', 'Sun, 25 Oct 2026 05:00:00 +0700')
        )),
        'https://www.cnbcindonesia.com/rss' => Http::response(rss('')),
    ]);

    $result = app(NewsRefresher::class)->refresh('national', limit: 10);

    expect($result['stored'])->toBe(0)
        ->and($result['warnings'])->not->toBeEmpty()
        ->and(NewsItem::query()->where('scope', 'national')->count())->toBe(10);
});

test('a local refresh with no new urls says so and keeps the edition', function () {
    Http::preventStrayRequests();

    $items = '';
    for ($i = 1; $i <= 10; $i++) {
        $items .= rssItem(
            'Bandung cerita '.$i,
            'https://jabar.antaranews.com/berita/'.(7000 + $i).'/a'.$i,
            'Thu, 12 Nov 2026 0'.(9 - ($i % 9)).':00:00 +0700',
        );
    }

    Http::fake([
        'https://jabar.antaranews.com/rss/terkini.xml' => Http::response(rss($items)),
    ]);

    $first = app(NewsRefresher::class)->refresh(only: 'loc-Jawa Barat', provinces: ['Jawa Barat'], limit: 10);
    $second = app(NewsRefresher::class)->refresh(only: 'loc-Jawa Barat', provinces: ['Jawa Barat'], limit: 10);

    expect($first['created'])->toBe(10)
        ->and($second['created'])->toBe(0)
        ->and($second['warnings'])->toContain('Jawa Barat: no new local articles; the previous rows are still shown.')
        ->and(NewsItem::query()->where('scope', 'local')->count())->toBe(10);
});

test('a local refresh keeps the newest ten and replaces the oldest two', function () {
    $oldest = [];

    for ($i = 1; $i <= 10; $i++) {
        $url = 'https://jabar.antaranews.com/berita/'.(8000 + $i).'/old-'.$i;
        $oldest[] = $url;

        NewsItem::factory()->create([
            'scope' => 'local',
            'location_id' => 'id-jawa-barat',
            'source' => 'Antara',
            'title' => 'Bandung old '.$i,
            'url' => $url,
            'published_at' => now()->subHours($i),
        ]);
    }

    $feed = rss(
        rssItem('Bandung baru satu', 'https://jabar.antaranews.com/berita/9001/new-1', now()->subMinute()->format('D, d M Y H:i:s O'))
        .rssItem('Bandung baru dua', 'https://jabar.antaranews.com/berita/9002/new-2', now()->subMinutes(2)->format('D, d M Y H:i:s O'))
    );

    Http::fake(['https://jabar.antaranews.com/rss/terkini.xml' => Http::response($feed)]);

    $result = app(NewsRefresher::class)->refresh(only: 'loc-Jawa Barat', provinces: ['Jawa Barat'], limit: 10);

    expect($result['created'])->toBe(2)
        ->and(NewsItem::query()->where('scope', 'local')->count())->toBe(10)
        ->and(NewsItem::query()->where('url', 'https://jabar.antaranews.com/berita/9001/new-1')->exists())->toBeTrue()
        ->and(NewsItem::query()->where('url', 'https://jabar.antaranews.com/berita/9002/new-2')->exists())->toBeTrue()
        ->and(NewsItem::query()->whereIn('url', [$oldest[9], $oldest[8]])->count())->toBe(0);
});
