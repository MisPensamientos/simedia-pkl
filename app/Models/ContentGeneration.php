<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One AI text request and its result. The job writes here; the UI polls it. */
#[Fillable(['content_id', 'user_id', 'status', 'output', 'error'])]
class ContentGeneration extends Model
{
    protected function casts(): array
    {
        return [
            'output' => 'array',
        ];
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
