<?php

use App\Models\NewsItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('the news identity index accepts its expression on the active driver', function () {
    $indexes = collect(Schema::getIndexes('news_items'))->pluck('name');

    expect($indexes)->toContain('news_items_url_scope_location_id_unique');
});

test('a national article can be stored once but not twice', function () {
    $row = [
        'scope' => 'national', 'location_id' => null, 'source' => 'Antara',
        'title' => 'Sample', 'summary' => 'Sample', 'url' => 'https://example.test/a',
        'published_at' => now(), 'is_breaking' => false,
    ];

    NewsItem::query()->create($row);

    expect(fn () => NewsItem::query()->create($row))
        ->toThrow(UniqueConstraintViolationException::class);
});
