<?php

namespace App\Models;

use App\Enums\VersionSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The text of a post at one point in time.
 *
 * Optional elements are nullable on purpose: the resource omits a key that has no value, and
 * coercing them to empty arrays here would erase the difference between absent and empty.
 */
#[Fillable([
    'content_id', 'label', 'source', 'headline', 'caption', 'hashtags', 'supporting_text',
    'cover_category', 'show_category', 'cover_handle', 'photo_credit', 'show_source', 'slide_show_source', 'slide_sources', 'credit_in_caption', 'slide_headlines', 'slide_bodies', 'slide_visual_briefs', 'slide_media_urls',
    'slide_framings', 'slide_media_types', 'slide_clips', 'slide_audio', 'slide_covers', 'slide_cover_selected', 'slide_template_overlays', 'slide_template_enabled', 'slide_hidden_slots', 'user_edited',
])]
class ContentVersion extends Model
{
    protected function casts(): array
    {
        return [
            'source' => VersionSource::class,
            'hashtags' => 'array',
            'slide_show_source' => 'array',
            'slide_sources' => 'array',
            'slide_headlines' => 'array',
            'slide_bodies' => 'array',
            'slide_visual_briefs' => 'array',
            'slide_media_urls' => 'array',
            'slide_framings' => 'array',
            'slide_media_types' => 'array',
            'slide_clips' => 'array',
            'slide_audio' => 'array',
            'slide_covers' => 'array',
            'slide_cover_selected' => 'array',
            'slide_template_overlays' => 'array',
            'slide_template_enabled' => 'array',
            'slide_hidden_slots' => 'array',
            'show_category' => 'boolean',
            'show_source' => 'boolean',
            'credit_in_caption' => 'boolean',
            'user_edited' => 'boolean',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
