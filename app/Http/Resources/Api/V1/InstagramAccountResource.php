<?php

namespace App\Http\Resources\Api\V1;

use App\Models\InstagramAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The account shape the rest of the app reads: publication grids, the dashboard, and the content
 * filter all key off this one.
 *
 * @mixin InstagramAccount
 */
class InstagramAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'owner_id' => (string) $this->user_id,
            // Bare, without `@`: the tile meta and the account filter compare this string, and the
            // accounts table renders the same form.
            'handle' => ltrim($this->displayHandle(), '@'),
            'username' => $this->username,
            'location' => $this->location,
            // The design the account publishes with, chosen during its setup. The Create wizard
            // seeds a new draft from it, so a post is saved against the account's template instead
            // of null.
            'template_id' => $this->template_id,
            'platform' => $this->platform,
            'profile_picture_url' => $this->publicProfilePictureUrl(),
            'ig_user_id' => $this->ig_user_id,
            'connected' => $this->isConnected(),
            'status' => $this->status,
            'external_status' => $this->external_status,
            'connected_at' => $this->connected_at?->toIso8601String(),
            'last_verified_at' => $this->last_verified_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'capabilities' => [
                'authorization' => true,
                // A seeded account is connected locally but has no provider reference, so Instagram
                // would refuse it at publish time. Saying so here lets the wizard disable the
                // button instead of letting the operator press one that always fails.
                'publication' => $this->isConnected() && (string) $this->connected_account_id !== '',
                'reconciliation' => $this->isConnected() && (string) $this->connected_account_id !== '',
                // No Instagram insights endpoint is wired yet; claiming otherwise would make the
                // Analytics page offer a number the backend cannot produce.
                'analytics' => false,
            ],
        ];
    }
}
