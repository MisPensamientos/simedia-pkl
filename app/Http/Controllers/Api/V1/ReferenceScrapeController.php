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
        $cacheKey = 'reference-scrape:v1:'.sha1($url);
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
        $rawImage = $data->imageUrls[0] ?? null;
        $imageUrl = is_string($rawImage) && $rawImage !== ''
            ? (str_starts_with($rawImage, '/') ? url($rawImage) : $rawImage)
            : null;
        $host = strtolower((string) parse_url($data->url, PHP_URL_HOST));
        $source = $data->author !== '' ? $data->author : (preg_replace('/^www\./', '', $host) ?? $host);

        $payload = [
            'id' => $data->shortCode,
            'title' => $title,
            'summary' => $data->caption,
            'source' => $source,
            'url' => $data->url,
            'image_url' => $imageUrl,
            'published_at' => $data->publishedAt,
            'platform' => $data->platform,
            'type' => $data->type,
        ];

        Cache::put($cacheKey, $payload, now()->addMinutes($ttlMinutes));

        return response()->json(['data' => $payload]);
    }
}
