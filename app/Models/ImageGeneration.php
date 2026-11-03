<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One generated image inside a batch, addressed by the slide it belongs to. */
#[Fillable(['batch_id', 'slide_index', 'status', 'url', 'error', 'duration_ms'])]
class ImageGeneration extends Model
{
    /** @return BelongsTo<ImageGenerationBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImageGenerationBatch::class);
    }
}
