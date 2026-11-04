<?php

namespace App\Models;

use App\Enums\ImageGenerationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One generated image inside a batch, addressed by the slide it belongs to.
 *
 * `status` is cast so the job and the resource read one vocabulary rather than comparing strings.
 */
#[Fillable(['batch_id', 'slide_index', 'status', 'prompt', 'output', 'error', 'duration_ms'])]
class ImageGeneration extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ImageGenerationStatus::class,
            'output' => 'array',
        ];
    }

    /** @return BelongsTo<ImageGenerationBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImageGenerationBatch::class, 'batch_id');
    }
}
