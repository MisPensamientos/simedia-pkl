<?php

namespace App\Models;

use App\Enums\AiGenerationStatus;
use Database\Factories\ContentGenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One AI text request and its result. The job writes here; the UI polls it. */
#[Fillable(['content_id', 'status', 'scope', 'input', 'output', 'version_id', 'error', 'provider', 'model'])]
class ContentGeneration extends Model
{
    /** @use HasFactory<ContentGenerationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => AiGenerationStatus::class,
            'input' => 'array',
            'output' => 'array',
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
}
