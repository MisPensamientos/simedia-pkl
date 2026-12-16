<?php

namespace App\Services\Search;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HTTP client for Keenable.ai v1 search and batch page/media extraction.
 *
 * Credentials are sent solely via `X-API-Key` and are never included in exceptions or logs.
 */
final class KeenableClient
{
    public function isConfigured(): bool
    {
        $key = config('services.keenable.api_key');

        return is_string($key) && trim($key) !== '';
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function search(string $query, array $options = []): array
    {
        $payload = array_filter([
            'query' => trim($query),
            'mode' => $options['mode'] ?? (string) config('services.keenable.search_mode', 'realtime'),
            'max_results' => max(1, min(50, (int) ($options['max_results'] ?? 15))),
            'site' => $options['site'] ?? null,
            'exclude_domains' => $options['exclude_domains'] ?? null,
            'published_after' => $options['published_after'] ?? null,
            'published_before' => $options['published_before'] ?? null,
            'snippet_max_length' => $options['snippet_max_length'] ?? 600,
        ], static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

        return $this->post('/v1/search', $payload);
    }

    /**
     * Fetch 1 to 20 pages in one batch call, returning clean Markdown content, primary cover
     * `image`, and up to `$images` extracted page image candidates.
     *
     * @param  list<string>  $urls
     * @return array<string, array<string, mixed>>
     */
    public function fetchBatch(
        array $urls,
        int $maxChars = 4000,
        int $images = 10,
        ?float $maxAgeHours = 0.0,
    ): array {
        $uniqueUrls = array_values(array_unique(array_filter(
            $urls,
            static fn (mixed $url): bool => is_string($url) && trim($url) !== '',
        )));

        if ($uniqueUrls === []) {
            return [];
        }

        $chunks = array_chunk($uniqueUrls, 20);
        $mapped = [];

        foreach ($chunks as $chunk) {
            $body = [
                'urls' => $chunk,
                'content' => [
                    'max_chars' => max(100, $maxChars),
                    'images' => max(0, min(25, $images)),
                ],
            ];

            if ($maxAgeHours !== null) {
                $body['retrieval'] = [
                    'max_age_hours' => $maxAgeHours == 0.0 ? 0 : $maxAgeHours,
                ];
            }

            $response = $this->post('/v1/fetch', $body);
            $results = is_array($response['results'] ?? null) ? $response['results'] : [];

            foreach ($results as $index => $entry) {
                if (! is_array($entry) || isset($entry['error'])) {
                    continue;
                }

                $requestedUrl = $chunk[$index] ?? null;
                $returnedUrl = is_string($entry['url'] ?? null) ? $entry['url'] : null;

                if (is_string($requestedUrl)) {
                    $mapped[$requestedUrl] = $entry;
                }

                if ($returnedUrl !== null && $returnedUrl !== $requestedUrl) {
                    $mapped[$returnedUrl] = $entry;
                }
            }
        }

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Keenable API (KEENABLE_API_KEY) is not configured on this server.');
        }

        $baseUrl = rtrim((string) config('services.keenable.base_url', 'https://api.keenable.ai'), '/');
        $apiKey = trim((string) config('services.keenable.api_key'));
        $timeout = max(5, (int) config('services.keenable.timeout', 20));

        try {
            $response = Http::withHeaders([
                'X-API-Key' => $apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->connectTimeout(min(8, $timeout))
                ->post($baseUrl.$path, $body);
        } catch (ConnectionException) {
            throw new RuntimeException('Could not reach Keenable API. Try again shortly.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('Keenable API rejected the configured KEENABLE_API_KEY.');
        }

        if ($response->status() === 429) {
            throw new RuntimeException('Keenable API rate limit reached. Try again in a moment.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Keenable API returned HTTP '.$response->status().'.');
        }

        $decoded = $response->json();

        if (! is_array($decoded)) {
            throw new RuntimeException('Keenable API returned an unreadable response.');
        }

        return $decoded;
    }
}
