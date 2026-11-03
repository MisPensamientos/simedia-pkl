<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An audit row for every state transition a publication makes. */
#[Fillable(['schedule_id', 'publication_attempt_id', 'from_state', 'to_state', 'note'])]
class PublicationStateLog extends Model
{
    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }
}
