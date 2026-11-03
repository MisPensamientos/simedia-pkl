<?php

namespace App\Models;

use Database\Factories\PostMetricFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One day of performance for one published post. */
#[Fillable([
    'user_id', 'content_id', 'instagram_account_id', 'date', 'likes', 'comments', 'views',
])]
class PostMetric extends Model
{
    /** @use HasFactory<PostMetricFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'likes' => 'integer',
            'comments' => 'integer',
            'views' => 'integer',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
