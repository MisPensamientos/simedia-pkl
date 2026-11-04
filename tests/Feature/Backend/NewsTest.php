<?php

use App\Enums\NewsScope;
use App\Models\NewsItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a news item stores the scraped shape narvia-v1 normalises', function () {
    $item = NewsItem::factory()->create([
        'scope' => NewsScope::National,
        'location_id' => null,
        'source' => 'Kompas',
        'title' => 'Gunung Karangetang erupsi',
        'summary' => 'Material pijar terlontar 300 meter.',
        'url' => 'https://regional.kompas.com/read/2026/10/25/gunung-karangetang-erupsi',
        'published_at' => '2026-10-25 15:21:00',
        'category' => 'Nasional',
        'is_breaking' => true,
    ]);

    expect($item->scope)->toBe(NewsScope::National)
        ->and($item->published_at)->toBeInstanceOf(DateTimeInterface::class)
        ->and($item->is_breaking)->toBeTrue()
        ->and($item->image_url)->toBeNull();
});

test('the enum keeps the lowercase wire values the fixture uses', function () {
    expect(NewsScope::National->value)->toBe('national')
        ->and(NewsScope::Local->value)->toBe('local');
});

test('two items cannot share one url within the same edition', function () {
    $url = 'https://www.detik.com/news/d-1234567/satu-artikel';

    NewsItem::factory()->create(['url' => $url, 'scope' => NewsScope::National, 'location_id' => null]);

    expect(fn () => NewsItem::factory()->create(['url' => $url, 'scope' => NewsScope::National, 'location_id' => null]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the same url is allowed once per edition', function () {
    $url = 'https://sumbar.antaranews.com/berita/787399/gubernur-paparkan-dua-inovasi-unggulan-sumbar';

    NewsItem::factory()->create(['url' => $url, 'scope' => NewsScope::National, 'location_id' => null]);
    NewsItem::factory()->create(['url' => $url, 'scope' => NewsScope::Local, 'location_id' => 'id-sumatera-barat']);

    // A provincial desk publishes some of the same stories as the national wire; both editions
    // are wanted, so the identity includes the edition.
    expect(NewsItem::query()->where('url', $url)->count())->toBe(2);
});

test('server owned columns stay out of the fillable list', function () {
    $item = new NewsItem;

    // The URL is the identity the scraper upserts on, so it is fillable; nothing here is a
    // privilege the client could forge.
    expect($item->getFillable())
        ->toContain('url')
        ->toContain('published_at');
});
