<?php

/**
 * News feeds the Create flow can draw from.
 *
 * The feed list is copied from `narvia-v1-fe/src/lib/narvia-news-source.ts` so the same cities and
 * the same national edition stay on offer. `location_id` values must match the account rows the
 * Accounts page carries.
 */
return [

    'feeds' => [
        [
            'key' => 'national',
            'scope' => 'national',
            'location_id' => null,
            'label' => 'Nasional',
            'category' => 'Nasional',
            'keyword' => 'Indonesia',
        ],
        [
            'key' => 'loc-jakarta',
            'scope' => 'local',
            'location_id' => 'loc-jakarta',
            'label' => 'Jakarta',
            'category' => 'Jakarta',
            'keyword' => 'Jakarta',
        ],
        [
            'key' => 'loc-bandung',
            'scope' => 'local',
            'location_id' => 'loc-bandung',
            'label' => 'Bandung',
            'category' => 'Bandung',
            'keyword' => 'Bandung',
        ],
        [
            'key' => 'loc-surabaya',
            'scope' => 'local',
            'location_id' => 'loc-surabaya',
            'label' => 'Surabaya',
            'category' => 'Surabaya',
            'keyword' => 'Surabaya',
        ],
        [
            'key' => 'loc-makassar',
            'scope' => 'local',
            'location_id' => 'loc-makassar',
            'label' => 'Makassar',
            'category' => 'Makassar',
            'keyword' => 'Makassar',
        ],
        [
            'key' => 'loc-denpasar',
            'scope' => 'local',
            'location_id' => 'loc-denpasar',
            'label' => 'Denpasar',
            'category' => 'Denpasar',
            'keyword' => 'Denpasar',
            'fallback_keyword' => 'Bali',
        ],
    ],

    /**
     * Publisher RSS endpoints.
     *
     * `narvia-v1-fe` scraped these publishers through the Python `news-watch` package. PHP cannot
     * depend on that package, so the refresh reads the publishers' own feeds instead. The domains
     * are the same ones the scrapers targeted; this list is also the SSRF allowlist, so a feed URL
     * can never point somewhere else.
     */
    'sources' => [
        'Kompas' => 'https://rss.kompas.com/api/feed/news',
        'Detik' => 'https://rss.detik.com/index.php/detikcom',
        'Kumparan' => 'https://kumparan.com/rss',
    ],

    'narasi_sitemap' => 'https://narasi.tv/sitemap/news.xml',

    /** At most two items per publisher, the same cap the reference implementation uses. */
    'max_per_source' => 2,

    'timeout' => (int) env('NEWS_FETCH_TIMEOUT', 20),

    'max_bytes' => (int) env('NEWS_FETCH_MAX_BYTES', 2_097_152),
];
