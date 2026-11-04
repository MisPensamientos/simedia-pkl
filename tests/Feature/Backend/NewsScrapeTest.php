<?php

use App\Services\News\NarasiSitemapParser;
use App\Services\News\NewsSourceNormalizer;

/**
 * The normalizer is the port of `narvia-v1-fe/src/lib/narvia-news-source.ts`.
 *
 * Every rule here was copied from that file, so the tests pin the same behaviour rather than a
 * second interpretation of it.
 */
$normalizer = fn (): NewsSourceNormalizer => new NewsSourceNormalizer;

$feed = [
    'key' => 'national',
    'scope' => 'national',
    'location_id' => null,
    'label' => 'Nasional',
    'category' => 'Nasional',
];

test('the source label comes from the publisher host and nothing else', function () use ($normalizer) {
    $n = $normalizer();

    expect($n->sourceForUrl('https://regional.kompas.com/read/2026/10/25/a'))->toBe('Kompas')
        ->and($n->sourceForUrl('https://www.detik.com/x/d-123/a'))->toBe('Detik')
        ->and($n->sourceForUrl('https://kumparan.com/someone/a-slug'))->toBe('Kumparan')
        ->and($n->sourceForUrl('https://narasi.tv/read/2026/10/25/a'))->toBe('Narasi TV')
        ->and($n->sourceForUrl('https://example.com/read/a'))->toBeNull();
});

test('listing and tag pages are never accepted as articles', function () use ($normalizer) {
    $n = $normalizer();

    expect($n->isArticleUrl('https://narasi.tv/tag/jakarta'))->toBeFalse()
        ->and($n->isArticleUrl('https://indeks.kompas.com/read/2026/10/25/a'))->toBeFalse()
        ->and($n->isArticleUrl('https://regional.kompas.com/read/2026/10/25/a'))->toBeTrue()
        ->and($n->isArticleUrl('https://www.detik.com/jabar/berita/d-7123456/a'))->toBeTrue()
        // A Detik page without the `d-<number>` segment is a section page.
        ->and($n->isArticleUrl('https://www.detik.com/jabar/berita'))->toBeFalse()
        ->and($n->isArticleUrl('https://kumparan.com/someone/a-slug'))->toBeTrue();
});

test('canonicalising drops the fragment and tracking parameters', function () use ($normalizer) {
    $n = $normalizer();

    expect($n->canonicalizeUrl('http://www.detik.com/a/d-1/x?utm_source=fb&utm_medium=social'))
        ->toBe('https://www.detik.com/a/d-1/x')
        ->and($n->canonicalizeUrl('https://www.detik.com/a/d-1/x?id=9&fbclid=abc'))
        ->toBe('https://www.detik.com/a/d-1/x?id=9')
        ->and($n->canonicalizeUrl('https://www.detik.com/a/d-1/x#komentar'))
        ->toBe('https://www.detik.com/a/d-1/x')
        ->and($n->canonicalizeUrl('ftp://example.com/x'))->toBeNull();
});

test('a published date is read from relative words as well as timestamps', function () use ($normalizer) {
    $n = $normalizer();

    expect($n->parsePublishedAt('just now'))->not->toBeNull()
        ->and($n->parsePublishedAt('baru saja'))->not->toBeNull()
        ->and($n->parsePublishedAt('3 hours ago'))->not->toBeNull()
        ->and($n->parsePublishedAt('2026-10-25T09:00:00+07:00'))->toBe('2026-10-25T02:00:00+00:00')
        ->and($n->parsePublishedAt(''))->toBeNull()
        ->and($n->parsePublishedAt('bukan tanggal'))->toBeNull();
});

test('normalising keeps two items per source and rejects the rest', function () use ($normalizer, $feed) {
    $n = $normalizer();

    $result = $n->normalize([
        ['title' => 'Kompas one', 'snippet' => 'a', 'url' => 'https://regional.kompas.com/read/2026/10/25/a', 'date' => '2026-10-25T09:00:00Z'],
        ['title' => 'Kompas two', 'snippet' => 'b', 'url' => 'https://regional.kompas.com/read/2026/10/25/b', 'date' => '2026-10-25T08:00:00Z'],
        ['title' => 'Kompas three', 'snippet' => 'c', 'url' => 'https://regional.kompas.com/read/2026/10/25/c', 'date' => '2026-10-25T07:00:00Z'],
        ['title' => 'Detik one', 'snippet' => 'd', 'url' => 'https://www.detik.com/x/d-1/a', 'date' => '2026-10-25T06:00:00Z'],
        ['title' => '', 'snippet' => 'e', 'url' => 'https://www.detik.com/x/d-2/b', 'date' => '2026-10-25T05:00:00Z'],
        ['title' => 'Blog', 'snippet' => 'f', 'url' => 'https://example.com/x', 'date' => '2026-10-25T04:00:00Z'],
        ['title' => 'Kompas one again', 'snippet' => 'g', 'url' => 'https://regional.kompas.com/read/2026/10/25/a', 'date' => '2026-10-25T09:00:00Z'],
    ], $feed, 8, 2);

    expect($result['items'])->toHaveCount(3)
        ->and(array_column($result['items'], 'source'))->toBe(['Kompas', 'Kompas', 'Detik'])
        ->and($result['duplicate_count'])->toBe(1)
        ->and(array_column($result['rejected'], 'reason'))
        ->toContain('source-limit')
        ->toContain('missing-title')
        ->toContain('unsupported-source');
});

test('normalised items carry every column the table stores', function () use ($normalizer, $feed) {
    $n = $normalizer();

    $result = $n->normalize([[
        'title' => '  <b>Kompas</b>   headline  ',
        'snippet' => 'A summary &amp; more',
        'url' => 'https://regional.kompas.com/read/2026/10/25/a?utm_source=x',
        'date' => '2026-10-25T09:00:00Z',
        'imageUrl' => 'https://asset.kompas.com/x.jpg',
    ]], $feed, 8, 2);

    $item = $result['items'][0];

    expect($item['title'])->toBe('Kompas headline')
        ->and($item['summary'])->toBe('A summary & more')
        ->and($item['url'])->toBe('https://regional.kompas.com/read/2026/10/25/a')
        ->and($item['scope'])->toBe('national')
        ->and($item['location_id'])->toBeNull()
        ->and($item['category'])->toBe('Nasional')
        ->and($item['is_breaking'])->toBeFalse()
        ->and($item['image_url'])->toBe('https://asset.kompas.com/x.jpg')
        ->and($item['external_id'])->toStartWith('news-national-');
});

test('an image from an untrusted host is dropped rather than stored', function () use ($normalizer, $feed) {
    $n = $normalizer();

    $result = $n->normalize([[
        'title' => 'Headline',
        'snippet' => 's',
        'url' => 'https://regional.kompas.com/read/2026/10/25/a',
        'date' => '2026-10-25T09:00:00Z',
        'imageUrl' => 'https://evil.example/tracker.jpg',
    ]], $feed, 8, 2);

    expect($result['items'][0]['image_url'])->toBeNull();
});

test('the narasi sitemap parser keeps only article urls with a date', function () {
    $xml = file_get_contents(base_path('tests/Fixtures/news/narasi-sitemap.xml'));

    $entries = (new NarasiSitemapParser)->parse($xml);

    expect($entries)->toHaveCount(2)
        ->and($entries[0]['title'])->toBe('Jakarta flood barriers tested ahead of the rainy season')
        ->and($entries[0]['url'])->toBe('https://narasi.tv/read/2026/10/25/jakarta-flood-barriers-tested')
        ->and($entries[0]['published_at'])->not->toBeNull();
});
