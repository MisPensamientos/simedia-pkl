<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ContentGeneration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One AI text request, in the shape the Create dialog polls.
 *
 * @mixin ContentGeneration
 */
class ContentGenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'status' => $this->status->value,
            'scope' => $this->scope,
            'version_id' => $this->version_id === null ? null : (int) $this->version_id,
            'output' => $this->output,
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
