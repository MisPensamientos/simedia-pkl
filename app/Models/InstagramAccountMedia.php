<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A live Instagram post synced directly from Instagram Graph API via Composio.
 *
 * Captures both posts published outside simedia (`content_id = null`) and posts matched to an
 * existing simedia `Content` record, so per-account analytics reflects the full account feed.
 */
#[Fillable([
    'instagram_account_id',
    'content_id',
    'external_media_id',
    'media_type',
    'media_product_type',
    'caption',
    'media_url',
    'thumbnail_url',
    'permalink',
    'published_at',
    'views',
    'reach',
    'likes',
    'comments',
    'shares',
    'saved',
    'synced_at',
])]
class InstagramAccountMedia extends Model
{
    protected $table = 'instagram_account_media';

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'synced_at' => 'datetime',
            'views' => 'integer',
            'reach' => 'integer',
            'likes' => 'integer',
            'comments' => 'integer',
            'shares' => 'integer',
            'saved' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<InstagramAccount, $this> */
    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class);
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
