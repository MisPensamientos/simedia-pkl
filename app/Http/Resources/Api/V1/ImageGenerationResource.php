<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ImageGeneration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One slide's image, in the shape the Create dialog reads.
 *
 * @mixin ImageGeneration
 */
class ImageGenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $output = is_array($this->output) ? $this->output : [];

        return [
            'id' => (int) $this->id,
            'slide_index' => (int) $this->slide_index,
            'status' => $this->status->value,
            'url' => $output['url'] ?? null,
            'width' => $output['width'] ?? null,
            'height' => $output['height'] ?? null,
            'error' => $this->error,
            'duration_ms' => $this->duration_ms,
        ];
    }
}
