<?php

namespace App\Models;

use App\Enums\NewsScope;
use App\Enums\Sentiment;
use Database\Factories\NewsItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One scraped article the Create flow can start from.
 *
 * The table is a cache of the publishers' feeds, not a source of truth: a refresh upserts by `url`,
 * so a row's id is stable across refreshes and a draft's `news_url` keeps pointing at something.
 */
#[Fillable([
    'scope', 'location_id', 'source', 'title', 'summary', 'sentiment', 'sentiment_reason', 'sentiment_at',
    'image_url', 'url', 'published_at', 'category', 'is_breaking',
])]
class NewsItem extends Model
{
    /** @use HasFactory<NewsItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'scope' => NewsScope::class,
            'sentiment' => Sentiment::class,
            'sentiment_at' => 'datetime',
            'published_at' => 'datetime',
            'is_breaking' => 'boolean',
        ];
    }
}
