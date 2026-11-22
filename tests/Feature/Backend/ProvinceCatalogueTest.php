<?php

use App\Services\News\NewsRefresher;
use App\Support\Provinces;

test('the catalogue lists thirty eight provinces without duplicates', function () {
    $provinces = config('regions.provinces');

    expect($provinces)->toBeArray()->toHaveCount(38)
        ->and(array_unique(array_column($provinces, 'name')))->toHaveCount(38)
        ->and(array_unique(array_column($provinces, 'id')))->toHaveCount(38);
});

test('every province has an island grouping and a readable name', function () {
    foreach (config('regions.provinces') as $province) {
        expect($province)->toHaveKeys(['id', 'name', 'island'])
            ->and($province['island'])->not->toBe('')
            // Names are official spellings: no stray whitespace and no all-caps shouting. Acronyms
            // such as DKI and DI stay capitalised, so this checks shape rather than title case.
            ->and($province['name'])->toBe(trim($province['name']))
            ->and($province['name'])->not->toBe(mb_strtoupper($province['name']))
            ->and($province['id'])->toStartWith('id-');
    }
});

test('the four papua provinces added in 2022 are present', function () {
    $names = Provinces::names();

    foreach (['Papua', 'Papua Barat', 'Papua Barat Daya', 'Papua Tengah', 'Papua Pegunungan', 'Papua Selatan'] as $name) {
        expect($names)->toContain($name);
    }
});

test('the reader rejects a name that is not in the catalogue', function () {
    expect(Provinces::isValid('Jawa Barat'))->toBeTrue()
        ->and(Provinces::isValid('jakarta'))->toBeFalse()
        ->and(Provinces::isValid(''))->toBeFalse()
        ->and(Provinces::isValid('Nowhere'))->toBeFalse();
});

test('the reader groups provinces by island for the picker', function () {
    $grouped = Provinces::byIsland();

    expect($grouped)->toHaveKey('Jawa')
        ->and($grouped['Jawa'])->toContain('Jawa Barat')
        ->and(array_sum(array_map('count', $grouped)))->toBe(38);
});

test('every regional feed is a verified publisher host and feedsFor merges them', function () {
    $urls = Provinces::feedsFor('Kalimantan Selatan');

    expect($urls)->toContain('https://kalsel.antaranews.com/rss/terkini.xml')
        ->and($urls)->toContain('https://www.detik.com/kalimantan/rss')
        ->and($urls)->toContain('https://banjarmasin.tribunnews.com/rss')
        ->and(array_unique($urls))->toBe($urls);

    foreach (config('regions.provinces') as $province) {
        foreach (($province['feeds'] ?? []) as $url) {
            expect(NewsRefresher::isAllowedFeed($url))->toBeTrue();
        }
    }
});
