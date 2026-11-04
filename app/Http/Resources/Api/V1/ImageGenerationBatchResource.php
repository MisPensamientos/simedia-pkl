<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\ImageGenerationStatus;
use App\Models\ImageGenerationBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One image batch with its slides.
 *
 * Counts are computed from the loaded slides so the batch and its items can never disagree about
 * how many images finished.
 *
 * @mixin ImageGenerationBatch
 */
class ImageGenerationBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $images = $this->relationLoaded('images') ? $this->images : $this->images()->get();

        return [
            'id' => (int) $this->id,
            'content_id' => (int) $this->content_id,
            'version_id' => $this->version_id === null ? null : (int) $this->version_id,
            'status' => $this->status->value,
            'total_count' => $images->count(),
            'generated_count' => $images->where('status', ImageGenerationStatus::Completed)->count(),
            'error' => $this->error,
            'items' => ImageGenerationResource::collection($images),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
