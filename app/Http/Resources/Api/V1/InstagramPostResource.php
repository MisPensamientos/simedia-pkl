<?php

namespace App\Http\Resources\Api\V1;

use App\Models\InstagramPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One scraped reference post, in the shape the picker reads.
 *
 * The keys follow the TypeScript `InstagramPost`, camelCase included, because the page is the only
 * consumer; a second spelling for the same field is how two surfaces drift apart.
 *
 * @mixin InstagramPost
 */
class InstagramPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'short_code' => $this->short_code,
            'handle' => $this->owner_username === null ? null : '@'.$this->owner_username,
            'type' => $this->type,
            'slide_count' => (int) $this->slide_count,
            'headline' => $this->headline(),
            'opening' => $this->opening(),
            'caption' => $this->caption ?? '',
            'hashtags' => $this->hashtags ?? [],
            'likes' => (int) $this->likes,
            'comments' => (int) $this->comments,
            'image_urls' => $this->image_urls ?? [],
            'video_url' => $this->video_url,
            // Display copy: the same file served from this origin, so a dead public media host
            // cannot break the picker. `image_urls` stays absolute for the save contract.
            'preview_urls' => array_map(
                fn (string $url): string => $this->previewUrl($url),
                $this->image_urls ?? [],
            ),
            'usable' => $this->usable === null ? null : (bool) $this->usable,
            'published_at' => $this->published_at?->toIso8601String(),
            'location' => $this->location,
        ];
    }

    /** A local media URL is served from this origin, even when the public host is down. */
    private function previewUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && str_starts_with($path, '/storage/') ? $path : $url;
    }

    /** The first sentence of the caption, trimmed for a card title. */
    private function headline(): string
    {
        $caption = trim((string) $this->caption);
        $first = preg_split('/[.!?\n]/u', $caption)[0] ?? $caption;

        return mb_strimwidth(trim($first), 0, 120, '…');
    }

    /** The rest of the caption, when the card has room for a second line. */
    private function opening(): string
    {
        $caption = trim((string) $this->caption);
        $parts = preg_split('/[.!?\n]/u', $caption);

        if (! is_array($parts) || count($parts) < 2) {
            return '';
        }

        return mb_strimwidth(trim(implode('. ', array_slice($parts, 1))), 0, 240, '…');
    }
}
