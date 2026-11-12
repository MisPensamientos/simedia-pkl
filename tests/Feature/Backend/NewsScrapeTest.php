<?php

use App\Services\News\KompasIndexReader;
use App\Services\News\NarasiSitemapParser;
use App\Services\News\NewsFetcher;
use App\Services\News\NewsSourceNormalizer;
use App\Services\News\ProvinceNewsCollector;
use Illuminate\Support\Facades\Http;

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
        ->and($n->sourceForUrl('https://www.antaranews.com/berita/5830867/a'))->toBe('Antara')
        ->and($n->sourceForUrl('https://www.cnnindonesia.com/nasional/20261104122437-32-1/a'))->toBe('CNN Indonesia')
        ->and($n->sourceForUrl('https://www.cnbcindonesia.com/market/20261104125646-17-1/a'))->toBe('CNBC Indonesia')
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
        ->and($n->isArticleUrl('https://kumparan.com/someone/a-slug'))->toBeTrue()
        // Antara's article urls carry the numeric id as the second segment.
        ->and($n->isArticleUrl('https://www.antaranews.com/berita/5830867/a-slug'))->toBeTrue()
        ->and($n->isArticleUrl('https://www.antaranews.com/terkini'))->toBeFalse()
        // CNN and CNBC share one shape: `<section>/<stamp>-<channel>-<id>/<slug>`.
        ->and($n->isArticleUrl('https://www.cnnindonesia.com/nasional/20261104122437-32-1423145/a-slug'))->toBeTrue()
        ->and($n->isArticleUrl('https://www.cnnindonesia.com/nasional'))->toBeFalse()
        ->and($n->isArticleUrl('https://www.cnbcindonesia.com/market/20261104125646-17-782238/a-slug'))->toBeTrue()
        ->and($n->isArticleUrl('https://www.cnbcindonesia.com/market'))->toBeFalse();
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

test('normalising keeps every valid item, dedupes, and rejects the rest', function () use ($normalizer, $feed) {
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

    expect($result['items'])->toHaveCount(4)
        ->and(array_count_values(array_column($result['items'], 'source')))
        ->toBe(['Kompas' => 3, 'Detik' => 1])
        ->and($result['duplicate_count'])->toBe(1)
        ->and(array_column($result['rejected'], 'reason'))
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

test('an article from a live publisher keeps its own picture', function () use ($normalizer, $feed) {
    $n = $normalizer();

    // These three feeds are the ones reachable from the server; their pictures live on their own
    // CDNs, so a host missing from the allowlist shows every card as an empty block.
    $result = $n->normalize([
        [
            'title' => 'Antara', 'snippet' => 'a',
            'url' => 'https://www.antaranews.com/berita/5830867/a',
            'date' => '2026-11-04T05:57:58+00:00',
            'imageUrl' => 'https://img.antaranews.com/cache/800x533/2026/11/04/IMG_5399.jpeg',
        ],
        [
            'title' => 'CNN', 'snippet' => 'b',
            'url' => 'https://www.cnnindonesia.com/nasional/20261104122437-32-1423145/a',
            'date' => '2026-11-04T05:58:41+00:00',
            'imageUrl' => 'https://akcdn.detik.net.id/visual/2026/11/04/thumbnail-video-1793766146632_169.jpeg?w=360&q=90',
        ],
        [
            'title' => 'CNBC', 'snippet' => 'c',
            'url' => 'https://www.cnbcindonesia.com/market/20261104125646-17-782238/a',
            'date' => '2026-11-04T05:58:17+00:00',
            'imageUrl' => 'https://awsimages.detik.net.id/visual/2026/10/28/ihsg-1793171038708_169.jpeg?w=1200&q=90',
        ],
    ], $feed, 8, 2);

    expect(array_column($result['items'], 'image_url'))->each->not->toBeNull()
        ->and(array_column($result['items'], 'source'))->toEqualCanonicalizing(['Antara', 'CNN Indonesia', 'CNBC Indonesia']);
});

test('a local feed keeps only the articles that name its city', function () use ($normalizer) {
    $n = $normalizer();

    // The local edition is built from a provincial desk, whose RSS also carries the national wire.
    // Only the headline decides, because the desk's own URL always names the province.
    $feed = ['key' => 'loc-jakarta', 'scope' => 'local', 'location_id' => 'loc-jakarta', 'label' => 'Jakarta', 'category' => 'Jakarta', 'keywords' => ['jakarta']];

    $result = $n->normalize([
        ['title' => 'Banjir di Jakarta Utara', 'snippet' => 'a', 'url' => 'https://jakarta.antaranews.com/berita/5001/a', 'date' => '2026-10-25T05:00:00Z'],
        ['title' => 'Harga cabai naik', 'snippet' => 'b', 'url' => 'https://www.antaranews.com/berita/5002/b', 'date' => '2026-10-25T04:00:00Z'],
        ['title' => 'Jakarta buka pasar malam', 'snippet' => 'c', 'url' => 'https://www.cnbcindonesia.com/news/20261025030000-4-9/pasar-malam', 'date' => '2026-10-25T03:00:00Z'],
        // The desk's own URL names Jakarta but the headline does not, so it is national wire.
        ['title' => 'IHSG ditutup melemah', 'snippet' => 'd', 'url' => 'https://jakarta.antaranews.com/berita/5004/d', 'date' => '2026-10-25T02:00:00Z'],
    ], $feed, 8, 2);

    expect(array_column($result['items'], 'title'))->toEqualCanonicalizing(['Banjir di Jakarta Utara', 'Jakarta buka pasar malam'])
        ->and(array_column($result['rejected'], 'reason'))->toContain('outside-location')
        ->and($result['items'][0]['location_id'])->toBe('loc-jakarta');
});

test('a local feed matches every word its province is published under', function () use ($normalizer) {
    $n = $normalizer();

    // "DKI Jakarta" is never written in a headline; the capital's stories say Jakarta.
    $feed = ['key' => 'loc-dki-jakarta', 'scope' => 'local', 'location_id' => 'id-dki-jakarta', 'label' => 'DKI Jakarta', 'category' => 'Jakarta', 'keywords' => ['jakarta']];

    $result = $n->normalize([
        ['title' => 'Kemacetan Jakarta pagi ini', 'snippet' => 'a', 'url' => 'https://www.cnnindonesia.com/nasional/20261025050000-20-1/a', 'date' => '2026-10-25T05:00:00Z'],
        ['title' => 'Banjir di Medan', 'snippet' => 'b', 'url' => 'https://www.antaranews.com/berita/5002/b', 'date' => '2026-10-25T04:00:00Z'],
    ], $feed, 8, 2);

    expect(array_column($result['items'], 'title'))->toBe(['Kemacetan Jakarta pagi ini']);
});

test('a province with no keywords keeps nothing rather than everything', function () use ($normalizer) {
    $n = $normalizer();

    // The empty string is contained in every headline, so a missing word list must not become a
    // filter that lets every national story into a local edition.
    $feed = ['key' => 'loc-unknown', 'scope' => 'local', 'location_id' => 'id-unknown', 'label' => 'Unknown', 'category' => 'Unknown'];

    $result = $n->normalize([
        ['title' => 'Anywhere at all', 'snippet' => 'a', 'url' => 'https://www.antaranews.com/berita/5002/b', 'date' => '2026-10-25T04:00:00Z'],
    ], $feed, 8, 2);

    expect($result['items'])->toBe([])
        ->and(array_column($result['rejected'], 'reason'))->toBe(['outside-location']);
});

test('the narasi sitemap parser keeps only article urls with a date', function () {
    $xml = file_get_contents(base_path('tests/Fixtures/news/narasi-sitemap.xml'));

    $entries = (new NarasiSitemapParser)->parse($xml);

    expect($entries)->toHaveCount(2)
        ->and($entries[0]['title'])->toBe('Jakarta flood barriers tested ahead of the rainy season')
        ->and($entries[0]['url'])->toBe('https://narasi.tv/read/2026/10/25/jakarta-flood-barriers-tested')
        ->and($entries[0]['published_at'])->not->toBeNull();
});

test('ten items are chosen round-robin, so no source dominates', function () use ($normalizer, $feed) {
    $candidates = [];

    foreach (['https://www.antaranews.com/berita/%d/a', 'https://www.cnnindonesia.com/nasional/20261112%06d-20-1/a', 'https://www.cnbcindonesia.com/news/20261112%06d-1-1/a'] as $pattern) {
        for ($i = 1; $i <= 20; $i++) {
            $candidates[] = [
                'title' => 'Headline '.$pattern.' '.$i,
                'snippet' => '',
                'url' => sprintf($pattern, $i),
                'date' => '2026-11-12T'.str_pad((string) (24 - $i), 2, '0', STR_PAD_LEFT).':00:00+00:00',
            ];
        }
    }

    $result = $normalizer()->normalize($candidates, $feed, 10);

    expect($result['items'])->toHaveCount(10)
        ->and($result['source_counts'])->toBe(['Antara' => 4, 'CNN Indonesia' => 3, 'CNBC Indonesia' => 3]);
});

test('a detik news sitemap becomes dated candidates', function () {
    $candidates = app(NewsFetcher::class)->sitemapCandidates(
        file_get_contents(base_path('tests/Fixtures/news/detik-sitemap.xml')),
    );

    expect($candidates)->toHaveCount(2)
        ->and($candidates[0]['title'])->toBe('Judul pertama')
        ->and($candidates[0]['url'])->toStartWith('https://news.detik.com/')
        ->and($candidates[0]['date'])->not->toBe('');
});

test('the kompas index reader follows article links and reads their meta', function () {
    Http::fake([
        'https://indeks.kompas.com/*' => Http::response(file_get_contents(base_path('tests/Fixtures/news/kompas-index.html'))),
        'https://www.kompas.com/read/*' => Http::response(file_get_contents(base_path('tests/Fixtures/news/kompas-article.html'))),
    ]);

    $candidates = app(KompasIndexReader::class)->candidates();

    expect($candidates)->not->toBeEmpty()
        ->and($candidates[0]['title'])->toBe('Judul Kompas')
        ->and($candidates[0]['imageUrl'])->toBe('https://asset.kompas.com/cover.jpg')
        ->and($candidates[0]['date'])->not->toBe('');
});

test('the DKI collector asks Antara metro, Kompas, and Detik for Jakarta candidates', function () {
    Http::preventStrayRequests();

    Http::fake([
        'https://www.antaranews.com/rss/metro.xml' => Http::response(
            '<?xml version="1.0"?><rss version="2.0"><channel><item>'
            .'<title>Kartu Layanan Gratis DKI Jakarta</title>'
            .'<link>https://www.antaranews.com/berita/9001/kartu-jakarta</link>'
            .'<pubDate>Thu, 12 Nov 2026 09:00:00 +0700</pubDate>'
            .'</item></channel></rss>'
        ),
        'https://search.kompas.com/*' => Http::response(
            '<a class="article-link" href="https://www.kompas.com/read/2026/11/12/kompas-jakarta">Kompas Jakarta</a>'
        ),
        'https://www.kompas.com/read/*' => Http::response(
            '<meta property="og:title" content="Kompas Jakarta" />'
            .'<meta property="article:published_time" content="2026-11-12T01:00:00+00:00" />'
            .'<meta property="og:image" content="https://asset.kompas.com/jakarta.jpg" />'
        ),
        'https://www.detik.com/search/*' => Http::response(
            '<a href="https://news.detik.com/berita/d-7001/jakarta">Detik Jakarta</a>'
        ),
        'https://news.detik.com/*' => Http::response(
            '<meta property="og:title" content="Detik Jakarta" />'
            .'<meta property="article:published_time" content="2026-11-12T02:00:00+00:00" />'
        ),
        'https://lapi.kumparan.com/*' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>'),
        'https://narasi.tv/*' => Http::response('<?xml version="1.0"?><urlset></urlset>'),
        'https://www.cnnindonesia.com/rss' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>'),
        'https://www.cnbcindonesia.com/rss' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>'),
    ]);

    $candidates = app(ProvinceNewsCollector::class)
        ->candidates('DKI Jakarta', ['jakarta']);

    $sources = array_map(fn (array $row): string => NewsSourceNormalizer::class, $candidates);

    expect($candidates)->toHaveCount(3)
        ->and(array_column($candidates, 'title'))->toContain('Kartu Layanan Gratis DKI Jakarta')
        ->and(array_column($candidates, 'title'))->toContain('Kompas Jakarta')
        ->and(array_column($candidates, 'title'))->toContain('Detik Jakarta');
});
