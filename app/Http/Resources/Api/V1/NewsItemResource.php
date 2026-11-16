<?php

namespace App\Http\Resources\Api\V1;

use App\Models\NewsItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One article, in the shape the Create page reads.
 *
 * The keys are camelCase because the TypeScript `NewsItem` is: the page is the only consumer, and a
 * second spelling for the same field is how two surfaces drift apart.
 *
 * @mixin NewsItem
 */
class NewsItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'title' => $this->title,
            'source' => $this->source,
            'url' => $this->url,
            'publishedAt' => $this->published_at?->toIso8601String(),
            'summary' => $this->summary,
            'sentiment' => $this->sentiment?->value,
            'sentimentReason' => $this->sentiment_reason,
            'imageUrl' => $this->image_url,
            'locationId' => $this->location_id,
            'category' => $this->category,
            'isBreaking' => (bool) $this->is_breaking,
            'scope' => $this->scope->value,
        ];
    }
}
