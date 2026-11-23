<?php

namespace App\Models;

use App\Enums\Sentiment;
use Database\Factories\SentimentPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Instagram post the operator searched for, with the class the model gave it and the drafts
 * written from it.
 *
 * A row belongs to the operator who searched, because the verdict and the drafts were paid for by
 * that search. The post's facts are refreshed on a re-search; `sentiment*`, `contra` and `pro` are
 * never rewritten by one.
 */
#[Fillable([
    'user_id', 'keyword', 'platform', 'url_hash', 'short_code', 'url', 'owner_username', 'caption', 'hashtags',
    'likes', 'comments', 'rank', 'score', 'ranked_at', 'type', 'slide_count', 'aspect', 'image_urls', 'video_url', 'published_at', 'synced_at',
    'sentiment', 'sentiment_reason', 'sentiment_at',
    'contra_content_id', 'contra_written_at', 'pro_content_id', 'pro_written_at',
])]
class SentimentPost extends Model
{
    /** @use HasFactory<SentimentPostFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'image_urls' => 'array',
            'sentiment' => Sentiment::class,
            'published_at' => 'datetime',
            'synced_at' => 'datetime',
            'ranked_at' => 'datetime',
            'sentiment_at' => 'datetime',
            'contra_written_at' => 'datetime',
            'pro_written_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function contraContent(): BelongsTo
    {
        return $this->belongsTo(Content::class, 'contra_content_id');
    }

    /** @return BelongsTo<Content, $this> */
    public function proContent(): BelongsTo
    {
        return $this->belongsTo(Content::class, 'pro_content_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope route binding to the signed-in owner, so another operator's row is a 404.
     *
     * @param  Builder<static>  $query
     * @param  mixed  $value
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): Builder
    {
        return $query->where($field ?? $this->getRouteKeyName(), $value)
            ->where('user_id', (int) auth()->id());
    }
}
