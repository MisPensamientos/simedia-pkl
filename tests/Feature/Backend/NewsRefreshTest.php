<?php

use App\Models\NewsItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * The refresh command writes what the publishers publish, normalised the way `narvia-v1` does.
 *
 * Every outbound call is faked: the command must be testable without the network, and the assertions
 * are about what lands in `news_items`, not about how a publisher formats its feed.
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

beforeEach(function () {
    Http::fake([
        'https://rss.kompas.com/*' => Http::response(rss(
            rssItem('Kompas pertama', 'https://regional.kompas.com/read/2026/10/25/a?utm_source=fb', 'Sun, 25 Oct 2026 09:00:00 +0700', 'Ringkasan satu')
            .rssItem('Kompas kedua', 'https://regional.kompas.com/read/2026/10/25/b', 'Sun, 25 Oct 2026 08:00:00 +0700')
            .rssItem('Kompas ketiga', 'https://regional.kompas.com/read/2026/10/25/c', 'Sun, 25 Oct 2026 07:00:00 +0700')
            .rssItem('Halaman tag', 'https://regional.kompas.com/tag/jakarta', 'Sun, 25 Oct 2026 06:00:00 +0700')
        )),
        'https://rss.detik.com/*' => Http::response(rss(
            rssItem('Detik pertama', 'https://www.detik.com/x/d-1/a', 'Sun, 25 Oct 2026 05:00:00 +0700')
        )),
        'https://kumparan.com/*' => Http::response(rss('')),
        'https://narasi.tv/sitemap/news.xml' => Http::response(
            file_get_contents(base_path('tests/Fixtures/news/narasi-sitemap.xml'))
        ),
    ]);
});

test('the refresh stores normalised rows and writes nothing else', function () {
    $this->artisan('news:refresh', ['--limit' => 8])->assertSuccessful();

    // Two per publisher is the cap; the third Kompas item and the tag page are rejected.
    expect(NewsItem::query()->where('source', 'Kompas')->count())->toBe(2)
        ->and(NewsItem::query()->where('source', 'Detik')->count())->toBe(1)
        ->and(NewsItem::query()->where('source', 'Narasi TV')->count())->toBeGreaterThan(0);

    $first = NewsItem::query()->where('source', 'Kompas')->orderByDesc('published_at')->first();

    expect($first->title)->toBe('Kompas pertama')
        ->and($first->url)->toBe('https://regional.kompas.com/read/2026/10/25/a')
        ->and($first->summary)->toBe('Ringkasan satu');
});

test('running the refresh twice updates the same rows instead of adding new ones', function () {
    $this->artisan('news:refresh', ['--limit' => 8])->assertSuccessful();

    $count = NewsItem::query()->count();

    $this->artisan('news:refresh', ['--limit' => 8])->assertSuccessful();

    expect(NewsItem::query()->count())->toBe($count);
});

test('a dry run reports without writing', function () {
    $this->artisan('news:refresh', ['--limit' => 8, '--dry-run' => true])->assertSuccessful();

    expect(NewsItem::query()->count())->toBe(0);
});

test('an unreachable publisher does not stop the refresh', function () {
    Http::fake([
        'https://rss.kompas.com/*' => Http::response('', 500),
        'https://rss.detik.com/*' => Http::response(rss(
            rssItem('Detik pertama', 'https://www.detik.com/x/d-1/a', 'Sun, 25 Oct 2026 05:00:00 +0700')
        )),
        'https://kumparan.com/*' => Http::response(rss('')),
        'https://narasi.tv/sitemap/news.xml' => Http::response('', 500),
    ]);

    $this->artisan('news:refresh', ['--limit' => 8])->assertSuccessful();

    expect(NewsItem::query()->where('source', 'Detik')->count())->toBe(1);
});

test('a feed host outside the allowlist is never fetched', function () {
    $this->artisan('news:refresh', ['--limit' => 8])->assertSuccessful();

    Http::assertNotSent(fn ($request) => ! str_contains($request->url(), 'kompas.com')
        && ! str_contains($request->url(), 'detik.com')
        && ! str_contains($request->url(), 'kumparan.com')
        && ! str_contains($request->url(), 'narasi.tv'));
});
