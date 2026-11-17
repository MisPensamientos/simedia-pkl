<?php

namespace App\Models;

use Database\Factories\InstagramPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One Instagram post the Create picker can start from.
 *
 * Rows are a cache of the scraper's last run for one province: a refresh replaces them, so a row's
 * id is stable only until that province is refreshed. Nothing here is owned by a user; which rows a
 * user sees is decided by the province of their accounts.
 */
#[Fillable([
    'location', 'short_code', 'owner_username', 'caption', 'hashtags', 'likes', 'comments',
    'type', 'slide_count', 'image_urls', 'video_url', 'usable', 'published_at', 'synced_at',
])]
class InstagramPost extends Model
{
    /** @use HasFactory<InstagramPostFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'image_urls' => 'array',
            'usable' => 'boolean',
            'published_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
