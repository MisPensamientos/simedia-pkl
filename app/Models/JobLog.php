<?php

namespace App\Models;

use App\Enums\JobLogStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'job_uuid', 'job_class', 'job_label', 'queue', 'status', 'http_status',
    'subject_label', 'attempts', 'duration_ms', 'error_message', 'context', 'started_at', 'finished_at',
])]
class JobLog extends Model
{
    use Prunable;

    protected function casts(): array
    {
        return [
            'status' => JobLogStatus::class,
            'context' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(30));
    }
}
