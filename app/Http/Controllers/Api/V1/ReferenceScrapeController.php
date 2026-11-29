<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Sentiment\SentimentPostScraper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Scrapes any public article or social link into a normalized reference payload for Batch and Create.
 */
class ReferenceScrapeController extends Controller
{
    public function store(Request $request, SentimentPostScraper $scraper): JsonResponse
    {
        set_time_limit(60);

        $validated = $request->validate([
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
        ]);

        $url = trim((string) $validated['url']);
        $cacheKey = 'reference-scrape:v3:'.sha1($url);
        $ttlMinutes = max(1, (int) config('services.serper.cache_minutes', 60));

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return response()->json(['data' => $cached]);
        }

        try {
            $data = $scraper->scrape($url, deferMedia: false);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        $firstLine = trim((string) (preg_split('/\R+/', trim($data->caption), 2)[0] ?? $data->caption));
        $title = Str::limit($firstLine !== '' ? $firstLine : $data->url, 180, '…');
        $normalizeMedia = static fn (?string $raw): ?string => is_string($raw) && trim($raw) !== ''
            ? (str_starts_with(trim($raw), '/') ? url(trim($raw)) : trim($raw))
            : null;
        $imageUrls = array_values(array_filter(array_map(
            static fn (mixed $entry): ?string => is_string($entry) ? $normalizeMedia($entry) : null,
            array_slice($data->imageUrls, 0, 5),
        )));
        $imageUrl = $imageUrls[0] ?? null;
        $videoUrl = $data->platform !== 'youtube' ? $normalizeMedia($data->videoUrl) : null;
        $mediaItems = [];

        foreach (array_slice($data->mediaItems, 0, 5) as $entry) {
            $normalizedUrl = $normalizeMedia($entry['url'] ?? null);

            if ($normalizedUrl === null) {
                continue;
            }

            $entryType = ($entry['type'] ?? 'image') === 'video' && $data->platform !== 'youtube' ? 'video' : 'image';
            $mediaItems[] = [
                'type' => $entryType,
                'url' => $normalizedUrl,
                'cover_url' => $normalizeMedia($entry['cover_url'] ?? null),
            ];
        }

        if ($mediaItems === []) {
            if ($videoUrl !== null) {
                $mediaItems[] = [
                    'type' => 'video',
                    'url' => $videoUrl,
                    'cover_url' => $imageUrl,
                ];
            } else {
                foreach ($imageUrls as $entryUrl) {
                    $mediaItems[] = [
                        'type' => 'image',
                        'url' => $entryUrl,
                        'cover_url' => null,
                    ];
                }
            }
        }

        $host = strtolower((string) parse_url($data->url, PHP_URL_HOST));
        $source = $data->author !== '' ? $data->author : (preg_replace('/^www\./', '', $host) ?? $host);

        $payload = [
            'id' => $data->shortCode,
            'title' => $title,
            'summary' => $data->caption,
            'source' => $source,
            'url' => $data->url,
            'image_url' => $imageUrl,
            'image_urls' => $imageUrls,
            'video_url' => $videoUrl,
            'media_items' => $mediaItems,
            'published_at' => $data->publishedAt,
            'platform' => $data->platform,
            'type' => $videoUrl !== null ? 'Video' : $data->type,
        ];

        Cache::put($cacheKey, $payload, now()->addMinutes($ttlMinutes));

        return response()->json(['data' => $payload]);
    }
}
