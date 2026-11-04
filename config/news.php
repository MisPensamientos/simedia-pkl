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
     * Publisher RSS endpoints.
     *
     * Which feeds are listed here is decided by what the server can actually reach, not by what
     * `narvia-v1-fe` scraped: Kompas now answers 403 (it wants an API key), Detik resets the
     * connection, Kumparan's feed is 404, and Narasi answers Cloudflare's challenge page. All four
     * are kept in the normalizer's vocabulary so old rows and links still resolve, but none of them
     * can produce a row. These three answer with real RSS and a picture per item.
     *
     * Together with `feed_hosts` this list is the SSRF allowlist: a feed URL can never point
     * somewhere else.
     */
    'sources' => [
        'Antara' => 'https://www.antaranews.com/rss/terkini.xml',
        'CNN Indonesia' => 'https://www.cnnindonesia.com/rss',
        'CNBC Indonesia' => 'https://www.cnbcindonesia.com/rss',
    ],

    /**
     * The hosts the per-province desks live on (`config/regions.php` names one URL each).
     *
     * Only this suffix is allowed, so the province feed field cannot be turned into a request to an
     * arbitrary host.
     */
    'feed_hosts' => ['.antaranews.com'],

    /** At most two items per publisher, the same cap the reference implementation uses. */
    'max_per_source' => 2,

    'timeout' => (int) env('NEWS_FETCH_TIMEOUT', 20),

    'max_bytes' => (int) env('NEWS_FETCH_MAX_BYTES', 2_097_152),
];
