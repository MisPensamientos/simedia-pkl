<?php

namespace App\Models;

use App\Enums\PublicationState;
use Database\Factories\ScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The logical publication the reader sees; attempts hang off it.
 *
 * `user_id` is not fillable: ownership is copied from the content it belongs to, never from input.
 */
#[Fillable(['content_id', 'instagram_account_id', 'state', 'scheduled_at', 'mode'])]
class Schedule extends Model
{
    /** @use HasFactory<ScheduleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'state' => PublicationState::class,
            'scheduled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /** @return BelongsTo<InstagramAccount, $this> */
    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class);
    }

    /** @return HasMany<PublicationAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(PublicationAttempt::class);
    }

    /** @return HasOne<PublicationAttempt, $this> */
    public function latestAttempt(): HasOne
    {
        return $this->hasOne(PublicationAttempt::class)->latestOfMany('attempt_number');
    }

    /** @return HasOne<PublicationAttempt, $this> */
    public function latestPublishedAttempt(): HasOne
    {
        return $this->hasOne(PublicationAttempt::class)->latestOfMany('attempt_number')
            ->where('state', PublicationState::Published->value);
    }
}
