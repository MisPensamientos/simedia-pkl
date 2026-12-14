<?php

namespace App\Models;

use App\Services\Composio\AccountAvatarMirror;
use Database\Factories\InstagramAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A publishing destination.
 *
 * `location`, `platform`, and `template_id` are not in the upstream schema: this app's account rows
 * carry them, so the port adds them rather than making the table view invent them.
 *
 * `user_id` is not fillable: ownership comes from the session, never from request input.
 */
#[Fillable([
    'connected_account_id', 'ig_user_id', 'username', 'profile_picture_url',
    'location', 'platform', 'template_id', 'status', 'external_status', 'connected_at',
    'last_verified_at', 'last_error', 'superseded_at', 'superseded_reason',
])]
class InstagramAccount extends Model
{
    /** @use HasFactory<InstagramAccountFactory> */
    use HasFactory;

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_DISCONNECTED = 'disconnected';

    public const STATUS_ERROR = 'error';

    /** Why a row was superseded: a newer connection for the same Instagram identity took over. */
    public const SUPERSEDED_DUPLICATE = 'duplicate_identity';

    /** An account is connected when it has a live token, not merely a row. */
    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED && $this->superseded_at === null;
    }

    public function isSuperseded(): bool
    {
        return $this->superseded_at !== null;
    }

    protected function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'last_verified_at' => 'datetime',
            'superseded_at' => 'datetime',
            'followers_count' => 'integer',
            'follows_count' => 'integer',
            'media_count' => 'integer',
            'insights_summary' => 'array',
            'insights_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ContentTarget, $this> */
    public function contentTargets(): HasMany
    {
        return $this->hasMany(ContentTarget::class);
    }

    /** @return HasMany<InstagramAccountMedia, $this> */
    public function accountMedia(): HasMany
    {
        return $this->hasMany(InstagramAccountMedia::class);
    }

    /** @return HasMany<InstagramAccountDailyInsight, $this> */
    public function dailyInsights(): HasMany
    {
        return $this->hasMany(InstagramAccountDailyInsight::class);
    }

    /**
     * The handle shown in the UI, which keeps the leading `@` the table renders.
     */
    public function displayHandle(): string
    {
        return str_starts_with((string) $this->username, '@')
            ? (string) $this->username
            : '@'.($this->username ?? '');
    }

    /**
     * Safe avatar URL for browser rendering.
     *
     * Legacy rows may still contain signed Meta CDN URLs (`scontent-*.cdninstagram.com`) that
     * expire with HTTP 403; withholding them lets the UI fall back cleanly without console errors.
     */
    public function publicProfilePictureUrl(): ?string
    {
        if (AccountAvatarMirror::isEphemeralCdnUrl($this->profile_picture_url)) {
            return null;
        }

        return $this->profile_picture_url;
    }

    /**
     * Scope route binding to the signed-in owner.
     *
     * @param  Builder<static>  $query
     * @param  mixed  $value
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): Builder
    {
        return $query->where($field ?? $this->getRouteKeyName(), $value)
            ->where('user_id', (int) auth()->id());
    }
}
