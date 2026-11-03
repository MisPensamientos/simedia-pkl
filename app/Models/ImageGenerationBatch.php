<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One image request for a whole slide set. */
#[Fillable([
    'content_id', 'user_id', 'status', 'provider', 'aspect', 'slide_count', 'scene_plan', 'error',
])]
class ImageGenerationBatch extends Model
{
    protected function casts(): array
    {
        return [
            'scene_plan' => 'array',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /** @return HasMany<ImageGeneration, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ImageGeneration::class, 'batch_id');
    }
}
