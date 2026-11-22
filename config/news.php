<?php

/**
 * News feeds the Create flow can draw from.
 *
 * There is one fixed edition, the national one. The local edition is not a fixed list of cities:
 * it is built from the provinces the workspace's accounts actually publish from, so a local feed
 * always matches an account. `App\Console\Commands\RefreshNews` reads those provinces and asks
 * `config/regions.php` for the words each one is published under.
 */
return [

    'national' => [
        'key' => 'national',
        'scope' => 'national',
        'location_id' => null,
        'label' => 'Nasional',
        'category' => 'Nasional',
    ],

    /**
     * Publisher readers.
     *
     * `rss` reads a feed, `sitemap` reads a news sitemap, and `kompas-index` follows the public
     * Kompas index because its RSS asks for an API key. The four reference publishers are added
     * beside the three feeds the app already had; the normalizer labels all seven.
     *
     * Together with `feed_hosts` this list is the SSRF allowlist: a source URL can never point
     * somewhere else.
     */
    'sources' => [
        'Antara' => ['kind' => 'rss', 'url' => 'https://www.antaranews.com/rss/terkini.xml'],
        'CNN Indonesia' => ['kind' => 'rss', 'url' => 'https://www.cnnindonesia.com/rss'],
        'CNBC Indonesia' => ['kind' => 'rss', 'url' => 'https://www.cnbcindonesia.com/rss'],
        'Kompas' => ['kind' => 'kompas-index', 'url' => 'https://indeks.kompas.com/'],
        'Detik' => ['kind' => 'sitemap', 'url' => 'https://news.detik.com/berita/sitemap_news.xml'],
        'Kumparan' => ['kind' => 'rss', 'url' => 'https://lapi.kumparan.com/v2.0/rss/'],
        'Narasi TV' => ['kind' => 'sitemap', 'url' => 'https://narasi.tv/sitemap/news.xml'],
    ],

    /**
     * The hosts the per-province desks live on (`config/regions.php` names one URL each).
     *
     * Only this suffix is allowed, so the province feed field cannot be turned into a request to an
     * arbitrary host.
     */
    'feed_hosts' => [
        '.antaranews.com', '.kompas.com', 'indeks.kompas.com', 'search.kompas.com',
        '.detik.com', '.kumparan.com', 'lapi.kumparan.com', '.narasi.tv',
        '.cnnindonesia.com', '.cnbcindonesia.com', '.tribunnews.com',
    ],

    /** Twenty cards per edition, the visible count the article picker uses. */
    'limit' => 20,

    /** A national refresh needs at least this many publishers before it may replace the old set. */
    'min_sources' => 2,

    /** A local edition keeps only articles published within this many days. */
    'local_max_age_days' => 3,

    'timeout' => (int) env('NEWS_FETCH_TIMEOUT', 20),
    'source_timeout' => (int) env('NEWS_SOURCE_TIMEOUT', 8),
    'connect_timeout' => (int) env('NEWS_CONNECT_TIMEOUT', 3),

    'max_bytes' => (int) env('NEWS_FETCH_MAX_BYTES', 2_097_152),
];
