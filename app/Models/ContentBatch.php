<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'title', 'reference_type', 'reference_label', 'reference_source', 'reference_url',
    'reference_image', 'reference_summary', 'custom_instructions', 'format', 'slide_count', 'image_style', 'status', 'total', 'completed', 'failed', 'error',
])]
class ContentBatch extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ContentBatchItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ContentBatchItem::class);
    }
}
