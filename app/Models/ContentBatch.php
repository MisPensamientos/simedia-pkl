<?php

namespace App\Models;

use App\Enums\ImageSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'title', 'reference_type', 'reference_label', 'reference_source', 'reference_url',
    'reference_image', 'uploaded_media', 'reference_summary', 'custom_instructions', 'stance',
    'format', 'slide_count', 'image_style', 'image_source', 'apply_template', 'auto_publish_mode',
    'stagger_minutes', 'status', 'total', 'completed', 'failed', 'error',
])]
class ContentBatch extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'image_source' => ImageSource::class,
            'uploaded_media' => 'array',
            'apply_template' => 'boolean',
            'stagger_minutes' => 'integer',
        ];
    }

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
