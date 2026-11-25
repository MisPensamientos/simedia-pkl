<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SentimentPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One searched post with its verdict and the Content draft for each stance.
 *
 * The keys follow the TypeScript `SentimentPost`. A slot with no draft stays null; the full
 * `ContentResource` lets the dialog show what was generated and open it in Create.
 *
 * @mixin SentimentPost
 */
class SentimentPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'keyword' => $this->keyword,
            'platform' => $this->platform ?? 'instagram',
            'short_code' => $this->short_code,
            'url' => $this->url,
            'handle' => $this->owner_username === null
                ? null
                : (($this->platform ?? 'instagram') === 'web' || str_starts_with((string) $this->owner_username, '@')
                    ? (string) $this->owner_username
                    : '@'.$this->owner_username),
            'caption' => $this->caption ?? '',
            'hashtags' => $this->hashtags ?? [],
            'likes' => (int) $this->likes,
            'comments' => (int) $this->comments,
            'type' => $this->type,
            'slide_count' => (int) $this->slide_count,
            'aspect' => $this->aspect,
            'image_urls' => $this->image_urls ?? [],
            'video_url' => $this->video_url,
            'published_at' => $this->published_at?->toIso8601String(),
            'sentiment' => $this->sentiment?->value,
            'sentiment_reason' => $this->sentiment_reason,
            'contra' => $this->whenLoaded('contraContent', fn (): ?array => $this->contraContent === null ? null : ContentResource::make($this->contraContent)->resolve()),
            'pro' => $this->whenLoaded('proContent', fn (): ?array => $this->proContent === null ? null : ContentResource::make($this->proContent)->resolve()),
            'contra_written_at' => $this->contra_written_at?->toIso8601String(),
            'pro_written_at' => $this->pro_written_at?->toIso8601String(),
        ];
    }
}
