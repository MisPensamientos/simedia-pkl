<?php

namespace App\Services\ImageGeneration;

use GdImage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Uses 9router Vision in one multimodal call to pick the best real photograph among scraped
 * Google Images candidates while rejecting data charts, infographics, text-heavy posters, and
 * semantic duplicates of already-used slides.
 */
final class GoogleImageVisionSelector
{
    private const THUMBNAIL_MAX_SIDE = 400;

    private const MAX_DECODE_PIXELS = 16_000_000;

    private const MAX_USED_THUMBNAILS = 4;

    public function isAvailable(): bool
    {
        if (! (bool) config('services.image_generation.google_vision_filter', true)) {
            return false;
        }

        $apiKey = config('services.ninerouter.api_key');
        $baseUrl = config('services.ninerouter.base_url');
        $model = config('services.ninerouter.vision_model') ?: config('services.ninerouter.model');

        return is_string($apiKey) && trim($apiKey) !== ''
            && is_string($baseUrl) && trim($baseUrl) !== ''
            && is_string($model) && trim($model) !== '';
    }

    /**
     * Downscales raw image bytes to a lightweight 320px JPEG data URI (~150-250 vision tokens).
     */
    public function makeThumbnailDataUri(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);

        if (! is_array($info) || ! isset($info[0], $info[1]) || ($info[0] * $info[1]) > self::MAX_DECODE_PIXELS) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);

        if (! $source instanceof GdImage) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width < 1 || $height < 1) {
            imagedestroy($source);

            return null;
        }

        $scale = min(1.0, self::THUMBNAIL_MAX_SIDE / max($width, $height));
        $targetW = max(1, (int) round($width * $scale));
        $targetH = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetW, $targetH);

        if (! $canvas instanceof GdImage) {
            imagedestroy($source);

            return null;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $white);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);

        ob_start();
        $ok = imagejpeg($canvas, null, 72);
        $jpeg = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($source);

        if ($ok !== true || ! is_string($jpeg) || $jpeg === '') {
            return null;
        }

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    /**
     * Evaluates 1..N candidate thumbnails against already-used slide thumbnails.
     *
     * @param  list<string>  $candidateThumbnails  Data URIs for candidates 1..N.
     * @param  list<string>  $usedThumbnails  Data URIs for already-used slides (Slide 1 cover, etc.).
     * @return array{status: 'picked'|'rejected_all'|'fallback', index: ?int}
     */
    public function select(array $candidateThumbnails, array $usedThumbnails = [], ?string $slideContext = null): array
    {
        if ($candidateThumbnails === []) {
            return ['status' => 'rejected_all', 'index' => null];
        }

        if (! $this->isAvailable()) {
            return ['status' => 'fallback', 'index' => 0];
        }

        $apiKey = trim((string) config('services.ninerouter.api_key'));
        $baseUrl = rtrim(trim((string) config('services.ninerouter.base_url')), '/');
        $model = trim((string) (config('services.ninerouter.vision_model') ?: config('services.ninerouter.model')));
        $url = str_ends_with($baseUrl, '/chat/completions') ? $baseUrl : $baseUrl.'/chat/completions';

        $count = count($candidateThumbnails);
        $contextLine = is_string($slideContext) && trim($slideContext) !== ''
            ? 'Slide context: '.mb_substr(trim($slideContext), 0, 220)."\n"
            : '';

        $content = [
            [
                'type' => 'text',
                'text' => $contextLine
                    ."Pick the single best CANDIDATE image (1 to {$count}) for an editorial Instagram slide.\n"
                    ."Strict rejection rules:\n"
                    ."1. MUST be a single clean, sharp, full-bleed real photograph. REJECT newspaper/magazine page scans, e-paper layouts, multi-column text pages, document/PDF screenshots, infographics, charts, graphs, data tables, posters, flyers, quotes, or multi-photo collages.\n"
                    ."2. REJECT video screenshots/thumbnails with burned-in subtitles, TV lower-third captions, channel logos, or blurred vertical side-bars (pillarbox/letterbox).\n"
                    ."3. REJECT any image with visible watermarks (diagonal text/grid watermarks, stock photo stamps, large media/publisher logo banners such as KOMPAS.com or ANTARA FOTO strips).\n"
                    ."4. REJECT blurry, pixelated, or visibly low-resolution images.\n"
                    ."5. MUST be visually distinct from every USED image (REJECT the same photo, zoomed/cropped version, mirrored copy, or near-identical shot).\n"
                    ."6. Prefer the clean photograph most relevant to the slide context.\n"
                    ."Reply ONLY with JSON: {\"pick\": 1..{$count}} or {\"pick\": null} if NO candidate passes all rules.",
            ],
        ];

        $recentUsed = array_slice($usedThumbnails, -self::MAX_USED_THUMBNAILS);

        foreach ($recentUsed as $i => $uri) {
            $num = $i + 1;
            $content[] = ['type' => 'text', 'text' => "USED #{$num} (already on earlier slides — do NOT pick duplicates of this):"];
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => $uri]];
        }

        foreach ($candidateThumbnails as $i => $uri) {
            $num = $i + 1;
            $content[] = ['type' => 'text', 'text' => "CANDIDATE #{$num}:"];
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => $uri]];
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(8)
                ->timeout(25)
                ->post($url, [
                    'model' => $model,
                    'temperature' => 0.1,
                    'max_tokens' => 40,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'user', 'content' => $content],
                    ],
                ]);
        } catch (Throwable $exception) {
            Log::warning('GoogleImageVisionSelector could not reach 9router vision', [
                'message' => mb_substr($exception->getMessage(), 0, 200),
            ]);

            return ['status' => 'fallback', 'index' => 0];
        }

        if (! $response->successful()) {
            Log::warning('GoogleImageVisionSelector rejected request', [
                'status' => $response->status(),
            ]);

            return ['status' => 'fallback', 'index' => 0];
        }

        $raw = data_get($response->json(), 'choices.0.message.content');

        if (is_array($raw)) {
            $raw = implode('', array_map(
                static fn (mixed $part): string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '',
                $raw,
            ));
        }

        if (! is_string($raw) || trim($raw) === '') {
            return ['status' => 'fallback', 'index' => 0];
        }

        $decoded = $this->decodeJson($raw);

        if (! is_array($decoded) || ! array_key_exists('pick', $decoded)) {
            return ['status' => 'fallback', 'index' => 0];
        }

        $pick = $decoded['pick'];

        if ($pick === null || $pick === 0 || $pick === 'null') {
            return ['status' => 'rejected_all', 'index' => null];
        }

        if (is_numeric($pick)) {
            $index = (int) $pick - 1;

            if ($index >= 0 && $index < $count) {
                return ['status' => 'picked', 'index' => $index];
            }
        }

        return ['status' => 'fallback', 'index' => 0];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $text): ?array
    {
        $candidate = trim($text);

        if (str_starts_with($candidate, '```')) {
            $candidate = preg_replace('/^```(?:json)?\s*/i', '', $candidate) ?? $candidate;
            $candidate = preg_replace('/\s*```$/', '', $candidate) ?? $candidate;
            $candidate = trim($candidate);
        }

        $decoded = json_decode($candidate, true);

        if (is_array($decoded)) {
            return $decoded;
        }

        $start = strpos($candidate, '{');
        $end = strrpos($candidate, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($candidate, $start, $end - $start + 1), true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
