<?php

namespace App\Services\Instagram;

use App\Services\Sentiment\SentimentPostScraper;

/**
 * Turns the actor's raw items into the shape the rest of the flow reads.
 *
 * Video is kept as a Reels reference now that Create supports a one-video Reel. A caption with
 * no letters or digits is dropped too:
 * emoji-only captions carry nothing an operator could rewrite, and the classifier would have to
 * guess. A repeated short code keeps its first occurrence, so the unique index is never asked to
 * reject what two hashtags both returned.
 */
final class PostNormalizer
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function normalize(array $items, bool $includeVideo = false, bool $requireVideo = false): array
    {
        $seen = [];
        $posts = [];

        foreach ($items as $item) {
            $code = $item['shortCode'] ?? null;

            if (! is_string($code) || $code === '' || isset($seen[$code])) {
                continue;
            }

            $type = $this->type($item, $includeVideo);
            $caption = is_string($item['caption'] ?? null) ? trim($item['caption']) : '';

            if ($type === null || preg_match('/[\p{L}\p{N}]/u', $caption) !== 1) {
                continue;
            }

            $seen[$code] = true;

            $images = $this->images($item);
            $videoUrl = $this->videoUrl($item, $type);

            // The picker can require a playable video; sentiment search keeps its historical
            // Video rows even when the actor omitted the URL.
            if ($type === 'Video' && $requireVideo && $videoUrl === null) {
                continue;
            }

            $posts[] = [
                'short_code' => $code,
                'owner_username' => is_string($item['ownerUsername'] ?? null) ? $item['ownerUsername'] : null,
                'caption' => $caption,
                'hashtags' => $this->hashtags($item),
                'likes' => max(0, (int) ($item['likesCount'] ?? 0)),
                'comments' => max(0, (int) ($item['commentsCount'] ?? 0)),
                'type' => $type,
                'slide_count' => $type === 'Carousel' ? max(1, count($images)) : 1,
                'aspect' => $this->aspect($item),
                'image_urls' => $images,
                'video_url' => $videoUrl,
                'published_at' => $this->timestamp($item),
            ];
        }

        return $posts;
    }

    /**
     * The formats the wizard supports, or null for anything else.
     *
     * @param  array<string, mixed>  $item
     */
    private function type(array $item, bool $includeVideo): ?string
    {
        return match ($item['type'] ?? null) {
            'Image' => 'Single Image',
            'Sidecar' => 'Carousel',
            'Video', 'Reel', 'Reels' => $includeVideo ? 'Video' : null,
            default => null,
        };
    }

    private function videoUrl(array $item, string $type): ?string
    {
        if ($type !== 'Video') {
            return null;
        }

        $url = $item['videoUrl']
            ?? $item['video_url']
            ?? $item['video']['url']
            ?? null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function images(array $item): array
    {
        $candidates = [];
        $children = $item['childPosts'] ?? null;

        if (is_array($children)) {
            foreach ($children as $child) {
                if (! is_array($child)) {
                    continue;
                }

                foreach (['displayUrl', 'display_url', 'thumbnailUrl', 'thumbnail_src'] as $key) {
                    if (is_string($child[$key] ?? null)) {
                        $candidates[] = $child[$key];
                    }
                }
            }
        }

        foreach (['displayUrl', 'display_url', 'thumbnailUrl', 'thumbnail_src'] as $key) {
            if (is_string($item[$key] ?? null)) {
                $candidates[] = $item[$key];
            }
        }

        if (is_array($item['images'] ?? null)) {
            foreach ($item['images'] as $entry) {
                if (is_string($entry)) {
                    $candidates[] = $entry;
                }
            }
        }

        $urls = [];
        foreach ($candidates as $candidate) {
            if (str_starts_with($candidate, 'https://') && ! in_array($candidate, $urls, true)) {
                $urls[] = $candidate;
            }
        }

        return array_slice($urls, 0, 5);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function hashtags(array $item): array
    {
        $tags = $item['hashtags'] ?? null;

        if (! is_array($tags)) {
            return [];
        }

        return array_values(array_filter($tags, 'is_string'));
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function aspect(array $item): ?string
    {
        $firstChild = is_array($item['childPosts'][0] ?? null) ? $item['childPosts'][0] : [];
        $width = $item['dimensionsWidth'] ?? $firstChild['dimensionsWidth'] ?? null;
        $height = $item['dimensionsHeight'] ?? $firstChild['dimensionsHeight'] ?? null;

        return SentimentPostScraper::classifyAspect(
            is_numeric($width) && (int) $width > 0 ? (int) $width : null,
            is_numeric($height) && (int) $height > 0 ? (int) $height : null,
        );
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function timestamp(array $item): string
    {
        $value = $item['timestamp'] ?? null;

        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        return now()->toIso8601String();
    }
}
