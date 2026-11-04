<?php

namespace App\Models;

use App\Enums\PublicationState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One try at sending a publication. Retries add rows; they never overwrite history. */
#[Fillable([
    'schedule_id', 'attempt_number', 'state', 'attempted_at', 'detail', 'external_container_id',
    'external_post_id', 'publication_url', 'error',
])]
class PublicationAttempt extends Model
{
    protected function casts(): array
    {
        return [
            'state' => PublicationState::class,
            'attempted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }
}
