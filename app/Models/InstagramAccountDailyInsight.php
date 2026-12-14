<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Daily account-level time-series metrics synced from Instagram Graph API (`INSTAGRAM_GET_USER_INSIGHTS`).
 */
#[Fillable([
    'instagram_account_id',
    'date',
    'reach',
    'follower_count',
])]
class InstagramAccountDailyInsight extends Model
{
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'reach' => 'integer',
            'follower_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<InstagramAccount, $this> */
    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class);
    }
}
