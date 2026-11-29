<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ContentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One text version.
 *
 * Optional elements are emitted only when they hold a value. An absent key means "not managed by
 * this version"; an empty array would mean "explicitly nothing", and the two must stay distinct
 * for the wizard to preserve what the operator typed.
 *
 * @mixin ContentVersion
 */
class ContentVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->id,
            'label' => $this->label,
            'source' => $this->source->value,
            'headline' => $this->headline,
            'caption' => $this->caption,
            'hashtags' => $this->hashtags,
            'user_edited' => $this->user_edited,
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        $optional = [
            'supporting_text', 'cover_category', 'show_category', 'cover_handle', 'photo_credit', 'show_source', 'slide_show_source', 'slide_sources', 'credit_in_caption', 'slide_headlines',
            'slide_bodies', 'slide_media_urls', 'slide_framings',
            'slide_visual_briefs', 'slide_media_types', 'slide_clips', 'slide_audio', 'slide_covers', 'slide_cover_selected', 'slide_template_overlays', 'slide_template_enabled', 'slide_hidden_slots',
        ];

        foreach ($optional as $key) {
            if ($this->{$key} !== null) {
                $payload[$key] = $this->{$key};
            }
        }

        return $payload;
    }
}
