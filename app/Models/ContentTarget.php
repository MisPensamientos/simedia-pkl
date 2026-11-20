<?php

namespace App\Models;

use Database\Factories\ContentTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where a post goes, and the frozen assets for that destination. */
#[Fillable(['instagram_account_id', 'template_id', 'media_urls', 'rendered_media_urls', 'rendered_fingerprint', 'rendered_video_urls', 'rendered_video_fingerprints', 'rendered_video_url', 'rendered_video_fingerprint', 'preview_url'])]
class ContentTarget extends Model
{
    /** @use HasFactory<ContentTargetFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'media_urls' => 'array',
            'rendered_media_urls' => 'array',
            'rendered_video_urls' => 'array',
            'rendered_video_fingerprints' => 'array',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /** @return BelongsTo<InstagramAccount, $this> */
    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class);
    }
}
