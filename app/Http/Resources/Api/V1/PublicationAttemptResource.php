<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PublicationAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One attempt at publishing.
 *
 * @mixin PublicationAttempt
 */
class PublicationAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'state' => $this->state->value,
            'at' => $this->attempted_at?->toIso8601String(),
            'detail' => $this->error ?? 'Attempt '.$this->attempt_number,
            'external_container_id' => $this->external_container_id,
            'external_post_id' => $this->external_post_id,
            'publication_url' => $this->publication_url,
        ];
    }
}
