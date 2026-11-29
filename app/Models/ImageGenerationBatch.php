<?php

namespace App\Models;

use App\Enums\ImageGenerationBatchStatus;
use App\Enums\ImageSource;
use Database\Factories\ImageGenerationBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One image request for a whole slide set.
 *
 * `status` covers the batch, each slide carries its own row, and the batch's state is the roll-up.
 * `user_id` is not fillable: ownership comes from the session.
 */
#[Fillable(['content_id', 'version_id', 'status', 'image_source', 'slide_count', 'scene_plan', 'error'])]
class ImageGenerationBatch extends Model
{
    /** @use HasFactory<ImageGenerationBatchFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ImageGenerationBatchStatus::class,
            'image_source' => ImageSource::class,
            'scene_plan' => 'array',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'version_id');
    }

    /** @return HasMany<ImageGeneration, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ImageGeneration::class, 'batch_id')->orderBy('slide_index');
    }
}
