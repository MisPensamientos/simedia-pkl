<?php

namespace App\Services\Instagram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads Instagram posts through the `apify/instagram-scraper` actor.
 *
 * The actor is called in its synchronous dataset mode: one request returns the items, so a refresh
 * needs no polling. Only hashtag searches are used — there is no location search and no search of
 * the operator's own account. The token comes from config and is never written into an exception.
 */
class ApifyInstagramClient
{
    /**
     * @param  list<string>  $hashtags  tags including the leading `#`
     * @return array<int, array<string, mixed>>
     */
    public function fetchPosts(array $hashtags, int $limitPerTag = 10): array
    {
        $token = config('services.apify.token');

        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Instagram scraping is not configured on this server.');
        }

        if ($hashtags === []) {
            return [];
        }

        $directUrls = array_values(array_map(
            static fn (string $tag): string => 'https://www.instagram.com/explore/tags/'.ltrim($tag, '#').'/',
            $hashtags,
        ));

        try {
            $response = Http::withToken(trim($token))
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('services.apify.timeout', 120))
                ->post(
                    rtrim((string) config('services.apify.base_url', 'https://api.apify.com/v2'), '/')
                    .'/acts/'.config('services.apify.actor', 'apify~instagram-scraper')
                    .'/run-sync-get-dataset-items',
                    [
                        'directUrls' => $directUrls,
                        // `reels` returns Reel metadata without media URLs for hashtag pages. The
                        // `posts` result includes the full item, including `videoUrl` and cover.
                        'resultsType' => 'posts',
                        'resultsLimit' => max(1, $limitPerTag),
                        'onlyPostsNewerThan' => (string) config('services.apify.newer_than', '30 days'),
                        'addParentData' => false,
                    ],
                );
        } catch (ConnectionException) {
            throw new RuntimeException('Instagram scraping could not be reached.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Instagram scraping was refused (HTTP '.$response->status().').');
        }

        $items = $response->json();

        if (! is_array($items)) {
            throw new RuntimeException('Instagram scraping returned no list.');
        }

        return array_values(array_filter($items, 'is_array'));
    }

    /**
     * Fetch one Instagram post by its permalink.
     *
     * Unlike a hashtag search, this is a direct URL lookup for `/p/` photos and carousels that
     * yt-dlp cannot read. The canonical URL drops tracking parameters before it reaches Apify.
     *
     * @return array<string, mixed>|null
     */
    public function fetchPostByUrl(string $postUrl): ?array
    {
        $token = config('services.apify.token');

        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Instagram scraping is not configured on this server.');
        }

        $canonical = $this->canonicalPostUrl($postUrl);

        if ($canonical === null) {
            return null;
        }

        try {
            $response = Http::withToken(trim($token))
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('services.apify.timeout', 120))
                ->post(
                    rtrim((string) config('services.apify.base_url', 'https://api.apify.com/v2'), '/')
                    .'/acts/'.config('services.apify.actor', 'apify~instagram-scraper')
                    .'/run-sync-get-dataset-items',
                    [
                        'directUrls' => [$canonical],
                        'resultsType' => 'posts',
                        'resultsLimit' => 1,
                        'addParentData' => false,
                    ],
                );
        } catch (ConnectionException) {
            throw new RuntimeException('Instagram scraping could not be reached.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Instagram scraping was refused (HTTP '.$response->status().').');
        }

        $items = $response->json();

        if (! is_array($items)) {
            throw new RuntimeException('Instagram scraping returned no list.');
        }

        $first = $items[0] ?? null;

        return is_array($first) ? $first : null;
    }

    private function canonicalPostUrl(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! is_string($parts['host'] ?? null) || ! is_string($parts['path'] ?? null)) {
            return null;
        }

        $host = strtolower($parts['host']);

        if ($host !== 'instagram.com' && ! str_ends_with($host, '.instagram.com')) {
            return null;
        }

        if (preg_match('#^/(p|reel|tv)/([A-Za-z0-9_-]+)/?#', $parts['path'], $matches) !== 1) {
            return null;
        }

        return 'https://www.instagram.com/'.$matches[1].'/'.$matches[2].'/';
    }
}
