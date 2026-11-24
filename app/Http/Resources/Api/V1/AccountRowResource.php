<?php

namespace App\Http\Resources\Api\V1;

use App\Models\InstagramAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The account shape the Accounts table and its detail dialog read.
 *
 * This is deliberately not the API `InstagramAccount` type: the table keys rows on a numeric id,
 * reads `location` and `platform`, and pairs each row with a `templateId`. The frontend defined
 * those fields before the backend existed, so the resource follows the table rather than the other
 * way round.
 *
 * @mixin InstagramAccount
 */
class AccountRowResource extends JsonResource
{
    /**
     * The value the table's mask helper is handed. It is a placeholder, not a secret: nothing here
     * ever holds a credential, and the column it stands in for lives in `narvia-v1`'s OAuth flow
     * that this port does not include.
     */
    private const PLACEHOLDER_SECRET = '••••••••••';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'handle' => ltrim($this->displayHandle(), '@'),
            'username' => (string) $this->username,
            'location' => (string) ($this->location ?? ''),
            'templateId' => (string) ($this->template_id ?? 'simedia-single-portal'),
            'platform' => $this->platform,
            'profilePictureUrl' => $this->publicProfilePictureUrl(),
            'connected' => $this->isConnected(),
            'mockSecret' => self::PLACEHOLDER_SECRET,
            'connectedAt' => $this->connected_at?->toIso8601String(),
            'lastVerifiedAt' => $this->last_verified_at?->toIso8601String(),
        ];
    }
}
