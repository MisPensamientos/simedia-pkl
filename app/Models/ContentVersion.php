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
    'cover_category', 'cover_handle', 'slide_headlines', 'slide_bodies', 'slide_media_urls',
    'slide_framings', 'user_edited',
])]
class ContentVersion extends Model
{
    protected function casts(): array
    {
        return [
            'source' => VersionSource::class,
            'hashtags' => 'array',
            'slide_headlines' => 'array',
            'slide_bodies' => 'array',
            'slide_media_urls' => 'array',
            'slide_framings' => 'array',
            'user_edited' => 'boolean',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
