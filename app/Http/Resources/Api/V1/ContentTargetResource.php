<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ContentTarget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One destination: which account, which template, and the frozen slide assets.
 *
 * @mixin ContentTarget
 */
class ContentTargetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'account_id' => (string) $this->instagram_account_id,
            'template_id' => $this->template_id,
            'media_urls' => array_values((array) ($this->media_urls ?? [])),
            'rendered_media_urls' => array_values((array) ($this->rendered_media_urls ?? [])),
            'rendered_fingerprint' => $this->rendered_fingerprint,
            'rendered_video_urls' => array_values((array) ($this->rendered_video_urls ?? [])),
            'rendered_video_fingerprints' => array_values((array) ($this->rendered_video_fingerprints ?? [])),
            'preview_url' => $this->preview_url,
        ];
    }
}
