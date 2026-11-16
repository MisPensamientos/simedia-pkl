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
     * Keyword search through a second actor, because the hashtag actor above cannot search captions.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchPosts(string $keyword, int $limit = 30): array
    {
        $token = config('services.apify.token');
        $actor = config('services.apify.keyword_actor');

        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Instagram scraping is not configured on this server.');
        }

        if (! is_string($actor) || trim($actor) === '') {
            throw new RuntimeException('Keyword search is not configured on this server.');
        }

        try {
            $response = Http::withToken(trim($token))
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('services.apify.timeout', 120))
                ->post(
                    rtrim((string) config('services.apify.base_url', 'https://api.apify.com/v2'), '/')
                    .'/acts/'.$actor.'/run-sync-get-dataset-items',
                    [
                        'keywords' => [trim($keyword)],
                        'maxItems' => max(1, $limit),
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
}
