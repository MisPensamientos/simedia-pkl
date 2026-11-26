<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Content;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One content row, in the exact shape `types/narvia-types.ts` declares.
 *
 * `id` stays a number because the frontend keys publication grids on it; `owner_id` is a string
 * because the type says string even though the column is a bigint.
 *
 * @mixin Content
 */
class ContentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'batch_id' => $this->batch_id,
            'owner_id' => (string) $this->user_id,
            'title' => $this->title,
            'content_type' => $this->content_type->value,
            'aspect' => $this->aspect->value,
            'status' => $this->status->value,
            'media_url' => $this->media_url,
            'news_source' => $this->news_source,
            'news_url' => $this->news_url,
            'text_style' => $this->text_style,
            'image_style' => $this->image_style?->value,
            'draft_ready' => $this->draft_ready_at !== null,
            'selected_version_id' => $this->selected_version_id,
            // Resolved to plain arrays here, not left as resource collections: the page resolves
            // this resource eagerly, and an unresolved nested collection stays an object, which
            // reached the browser as `{"0": {...}}` and broke every `.find`/`.map` on it.
            'versions' => $this->whenLoaded(
                'versions',
                fn (): array => ContentVersionResource::collection($this->versions)->resolve(),
            ),
            'targets' => $this->whenLoaded(
                'targets',
                fn (): array => ContentTargetResource::collection($this->targets)->resolve(),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
