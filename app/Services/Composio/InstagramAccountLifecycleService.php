<?php

namespace App\Services\Composio;

use App\Exceptions\Publishing\ComposioException;
use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * The Instagram connection lifecycle through Composio.
 *
 *   connect    -> auth config -> /connected_accounts/link -> redirect_url
 *   complete   -> GET connected account (ACTIVE) -> identity -> persist
 *   verify     -> repeat the server-side check
 *   reconnect  -> a new link session; the reference may change
 *   disconnect -> local by default; the provider can be asked to revoke
 *
 * Ported from `narvia-v1`. The pending-session cache is what stops an arbitrary
 * `connected_account_id` from being claimed by whoever guesses it.
 */
class InstagramAccountLifecycleService
{
    public const TOOLKIT_INSTAGRAM = 'instagram';

    public const AUTH_CONFIG_NAME = 'simedia Instagram';

    public const EXTERNAL_STATUS_ACTIVE = 'ACTIVE';

    /** How long a Connect Link session may be completed. */
    private const CONNECT_SESSION_TTL_MINUTES = 15;

    public function __construct(
        private readonly ComposioClient $client,
        private readonly InstagramIdentityResolver $identities,
        private readonly ComposioUserIdResolver $userIds,
        private readonly ?AccountAvatarMirror $avatars = null,
    ) {}

    private function mirrorAvatar(?string $incoming, ?string $fallback = null): ?string
    {
        $mirrored = ($this->avatars ?? new AccountAvatarMirror)->mirror($incoming);

        if ($mirrored !== null) {
            return $mirrored;
        }

        return AccountAvatarMirror::isEphemeralCdnUrl($fallback) ? null : $fallback;
    }

    /**
     * @return array{connected_account_id: string, redirect_url: ?string, expires_at: ?string}
     */
    public function connect(User $user, ?string $callbackUrl = null): array
    {
        $session = $this->client->createLinkSession(
            authConfigId: $this->resolveAuthConfigId(),
            userId: $this->userIds->forUser($user),
            callbackUrl: $callbackUrl,
            allowMultiple: true,
        );

        $connectedAccountId = $this->extractConnectedAccountId($session);

        if ($connectedAccountId === null) {
            throw new ComposioException('Composio returned no connected_account_id for the link session.');
        }

        // The reference is bound to the user who started the link, so complete() only accepts a
        // session that user created.
        Cache::put(
            $this->pendingKey($user),
            true,
            now()->addMinutes(self::CONNECT_SESSION_TTL_MINUTES),
        );

        return [
            'connected_account_id' => $connectedAccountId,
            'redirect_url' => $this->stringAt($session, ['redirect_url', 'data.redirect_url']),
            'expires_at' => $this->stringAt($session, ['expires_at', 'data.expires_at']),
        ];
    }

    /**
     * Finish a link session once the identity is verified.
     */
    public function completeConnection(User $user, string $connectedAccountId): InstagramAccount
    {
        if ($connectedAccountId === '') {
            throw new ComposioException('The connected account reference is empty.');
        }

        // The reference a browser returns is not necessarily the one the link response carried:
        // Composio shows a `ca_` id when the session is created and issues a different one when the
        // operator actually authorises, so a session keyed on that id rejected every real
        // connection. The session is therefore one pending claim per user, valid for the same short
        // window, and the reference is verified against the provider below instead of against the
        // cache. Connect and reconnect sessions are both single use.
        // Read, not pulled: a provider that is still finishing must not cost the operator the
        // session. The keys are spent below, once the connection is actually stored.
        $pendingConnect = Cache::get($this->pendingKey($user));
        $reconnectAccountId = Cache::get($this->reconnectKey($user));

        if (! $pendingConnect && $reconnectAccountId === null) {
            throw new ComposioException('The Instagram connection session is invalid or has expired.');
        }

        $reconnectAccountId = is_string($reconnectAccountId) && ctype_digit($reconnectAccountId)
            ? (int) $reconnectAccountId
            : null;

        try {
            $detail = $this->client->getConnectedAccount($connectedAccountId);
        } catch (ComposioException $exception) {
            // A reference the provider does not know is what the operator can act on: the link was
            // never authorised, or it belongs to someone else.
            throw new ComposioException(
                'The Instagram connection session is invalid or has expired.',
                statusCode: $exception->statusCode,
                previous: $exception,
            );
        }

        $externalStatus = $this->extractExternalStatus($detail);

        // The session proves this user started a connection; this proves the reference they came
        // back with is one the provider issued to them. A reference someone else obtained fails here
        // rather than being stored under this account.
        $this->assertReferenceBelongsToUser($user, $connectedAccountId, $detail);

        if ($externalStatus !== self::EXTERNAL_STATUS_ACTIVE) {
            // 409: the link is good, the provider is not done. The page retries the same reference.
            throw new ComposioException(
                "The Instagram connection is not ready yet (provider status: {$externalStatus}). Try again in a moment.",
                statusCode: 409,
            );
        }

        $identity = $this->identities->resolveForConnection($user, $connectedAccountId);

        // Spent only now: the identity resolved, so nothing below can send the operator back to the
        // Connect link for a failure that was not theirs.
        Cache::forget($this->pendingKey($user));
        Cache::forget($this->reconnectKey($user));

        return DB::transaction(function () use ($user, $connectedAccountId, $identity, $externalStatus, $reconnectAccountId): InstagramAccount {
            if ($reconnectAccountId !== null) {
                return $this->completeReconnect($user, $reconnectAccountId, $connectedAccountId, $identity, $externalStatus);
            }

            $existing = $this->findActiveByIdentity($user, $identity['ig_user_id'], true);

            if ($existing === null) {
                $existing = InstagramAccount::query()
                    ->where('connected_account_id', $connectedAccountId)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null && (int) $existing->user_id !== (int) $user->id) {
                    throw new ComposioException('This connected account is already linked to another user.');
                }
            }

            if ($existing !== null) {
                $currentReference = (string) $existing->connected_account_id;
                $referenceChanged = $currentReference !== $connectedAccountId;

                if ($referenceChanged && $existing->isConnected()) {
                    // The identity already has a live connection; the new one is a duplicate.
                    $this->revokeQuietly($connectedAccountId);
                } elseif ($referenceChanged) {
                    $existing->connected_account_id = $connectedAccountId;
                }

                $this->supersedeOtherRows($user, $identity['ig_user_id'], $existing->id);

                $existing->fill([
                    'ig_user_id' => $identity['ig_user_id'],
                    'username' => $identity['username'],
                    'profile_picture_url' => $this->mirrorAvatar($identity['profile_picture_url'], $existing->profile_picture_url),
                    'status' => InstagramAccount::STATUS_CONNECTED,
                    'external_status' => $externalStatus,
                    'connected_at' => $existing->connected_at ?? now(),
                    'last_verified_at' => now(),
                    'last_error' => null,
                    'superseded_at' => null,
                    'superseded_reason' => null,
                    // A connection that comes back through the link flow is a new authorisation, so
                    // the province and template collected for the previous one are asked again.
                    'location' => null,
                    'template_id' => null,
                ])->save();

                return $existing->fresh();
            }

            $account = new InstagramAccount;
            $account->fill([
                'connected_account_id' => $connectedAccountId,
                'ig_user_id' => $identity['ig_user_id'],
                'username' => $identity['username'],
                'profile_picture_url' => $this->mirrorAvatar($identity['profile_picture_url']),
                'status' => InstagramAccount::STATUS_CONNECTED,
                'external_status' => $externalStatus,
                'connected_at' => now(),
                'last_verified_at' => now(),
            ]);
            // Ownership is server-owned and therefore not fillable.
            $account->forceFill(['user_id' => $user->id])->save();

            return $account;
        });
    }

    /**
     * Re-check an account against the provider.
     *
     * Throws `ComposioException` only when Composio rate-limits the call (HTTP 429), leaving the
     * account untouched so the caller can stop and retry later. Any other provider error is
     * recorded on the account and the updated row is returned.
     *
     * @throws ComposioException
     */
    public function verify(InstagramAccount $account): InstagramAccount
    {
        try {
            $detail = $this->client->getConnectedAccount((string) $account->connected_account_id);
        } catch (ComposioException $exception) {
            if ($exception->isRateLimited()) {
                throw $exception;
            }

            return $this->markError($account, $exception->getMessage());
        }

        $externalStatus = $this->extractExternalStatus($detail);

        if ($externalStatus !== self::EXTERNAL_STATUS_ACTIVE) {
            $account->fill([
                'status' => InstagramAccount::STATUS_DISCONNECTED,
                'external_status' => $externalStatus,
                'last_error' => null,
            ])->save();

            return $account->fresh();
        }

        try {
            $identity = $this->identities->resolve($account);
        } catch (ComposioException $exception) {
            if ($exception->isRateLimited()) {
                throw $exception;
            }

            return $this->markError($account, $exception->getMessage(), $externalStatus);
        }

        return DB::transaction(function () use ($account, $identity, $externalStatus): InstagramAccount {
            if ($account->user !== null) {
                $this->supersedeOtherRows($account->user, $identity['ig_user_id'], $account->id);
            }

            $account->fill([
                'ig_user_id' => $identity['ig_user_id'],
                'username' => $identity['username'],
                'profile_picture_url' => $this->mirrorAvatar($identity['profile_picture_url'], $account->profile_picture_url),
                'status' => InstagramAccount::STATUS_CONNECTED,
                'external_status' => $externalStatus,
                'last_verified_at' => now(),
                'last_error' => null,
            ])->save();

            return $account->fresh();
        });
    }

    /**
     * @return array{account: InstagramAccount, redirect_url: ?string, expires_at: ?string}
     */
    public function reconnect(InstagramAccount $account, User $user, ?string $callbackUrl = null): array
    {
        if ((int) $account->user_id !== (int) $user->id) {
            throw new ComposioException('This Instagram account does not belong to the signed-in user.');
        }

        $session = $this->client->createLinkSession(
            authConfigId: $this->resolveAuthConfigId(),
            userId: $this->userIds->forUser($user),
            callbackUrl: $callbackUrl,
            allowMultiple: true,
        );

        $newReference = $this->extractConnectedAccountId($session);

        if ($newReference === null) {
            throw new ComposioException('Composio returned no connected_account_id for the reconnect.');
        }

        $owner = InstagramAccount::query()->where('connected_account_id', $newReference)->first();

        if ($owner !== null && $owner->id !== $account->id) {
            throw new ComposioException('The new connected account is already linked to another Instagram account.');
        }

        // The row is not touched until the callback succeeds: the local account id is held for this
        // user, and complete() uses that binding to update this same row.
        Cache::put(
            $this->reconnectKey($user),
            (string) $account->id,
            now()->addMinutes(self::CONNECT_SESSION_TTL_MINUTES),
        );

        return [
            'account' => $account->fresh(),
            'redirect_url' => $this->stringAt($session, ['redirect_url', 'data.redirect_url']),
            'expires_at' => $this->stringAt($session, ['expires_at', 'data.expires_at']),
        ];
    }

    public function disconnect(InstagramAccount $account, bool $revoke = false, bool $delete = false): InstagramAccount
    {
        if ($revoke && $delete) {
            throw new ComposioException('Choose one: revoke or delete.');
        }

        $reference = (string) $account->connected_account_id;
        $revoked = false;

        if ($reference !== '') {
            if ($revoke) {
                // Instagram has no programmatic revocation, and Composio answers 400 for it. The
                // operator asked to stop publishing from this account; refusing that because the
                // provider cannot revoke the token would leave them stuck with it. The local
                // connection is what this action owns, so it changes either way, and
                // `external_status` stays honest about whether the token was actually revoked.
                try {
                    $this->client->revokeConnectedAccount($reference);
                    $revoked = true;
                } catch (ComposioException $exception) {
                    Log::warning('The provider could not revoke the connection; disconnecting locally', [
                        'account_id' => $account->id,
                        'error' => $this->sanitize($exception->getMessage()),
                    ]);
                }
            }

            if ($delete) {
                $this->client->deleteConnectedAccount($reference);
            }
        }

        $account->fill([
            'status' => InstagramAccount::STATUS_DISCONNECTED,
            'external_status' => $revoked ? 'REVOKED' : $account->external_status,
            'last_error' => null,
        ])->save();

        return $account->fresh();
    }

    /**
     * Permanently delete a disconnected account locally and remove its session on Composio.
     *
     * @return array{id: int, deleted: bool, composio_deleted: bool}
     */
    public function purge(InstagramAccount $account): array
    {
        if ($account->isConnected()) {
            throw new ComposioException('Disconnect the account before deleting it.');
        }

        $reference = (string) $account->connected_account_id;
        $composioDeleted = false;

        if ($reference !== '') {
            try {
                $this->client->deleteConnectedAccount($reference);
                $composioDeleted = true;
            } catch (ComposioException $exception) {
                if ($exception->statusCode === 404) {
                    $composioDeleted = true;
                } else {
                    throw $exception;
                }
            }
        }

        $avatarPath = (string) $account->profile_picture_url;

        if (str_starts_with($avatarPath, '/storage/avatars/')) {
            Storage::disk('public')->delete(ltrim(str_replace('/storage/', '', $avatarPath), '/'));
        }

        $id = $account->id;
        $account->delete();

        return [
            'id' => $id,
            'deleted' => true,
            'composio_deleted' => $composioDeleted,
        ];
    }

    /**
     * @param  array{ig_user_id: string, username: ?string, profile_picture_url: ?string}  $identity
     */
    private function completeReconnect(
        User $user,
        int $reconnectAccountId,
        string $connectedAccountId,
        array $identity,
        string $externalStatus,
    ): InstagramAccount {
        $existing = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->whereKey($reconnectAccountId)
            ->lockForUpdate()
            ->first();

        if ($existing === null || $existing->isSuperseded()) {
            throw new ComposioException('The account to reconnect is not available.');
        }

        $knownIdentity = (string) ($existing->ig_user_id ?? '');

        if ($knownIdentity !== '' && $knownIdentity !== $identity['ig_user_id']) {
            throw new ComposioException('The authorised Instagram account differs from the one being reconnected.');
        }

        $referenceOwner = InstagramAccount::query()
            ->where('connected_account_id', $connectedAccountId)
            ->where('id', '<>', $existing->id)
            ->lockForUpdate()
            ->first();

        if ($referenceOwner !== null) {
            throw new ComposioException('The new connection reference is already used by another account.');
        }

        $this->supersedeOtherRows($user, $identity['ig_user_id'], $existing->id);

        $existing->fill([
            'connected_account_id' => $connectedAccountId,
            'ig_user_id' => $identity['ig_user_id'],
            'username' => $identity['username'],
            'profile_picture_url' => $this->mirrorAvatar($identity['profile_picture_url'], $existing->profile_picture_url),
            'status' => InstagramAccount::STATUS_CONNECTED,
            'external_status' => $externalStatus,
            'connected_at' => $existing->connected_at ?? now(),
            'last_verified_at' => now(),
            'last_error' => null,
            'superseded_at' => null,
            'superseded_reason' => null,
            // Reconnecting reauthorises the account, so its setup is collected again rather than
            // inherited from the session that just ended.
            'location' => null,
            'template_id' => null,
        ])->save();

        return $existing->fresh();
    }

    /**
     * Refuse a connection reference the provider did not issue for this user.
     *
     * The session only proves that this user started a link; it cannot prove which reference they
     * came back with, because the provider issues that id after the link page opens. The provider's
     * own record of the owner is what closes that gap. A user whose record carries no owner is
     * accepted: the identity lookup below already refuses anything this user cannot act on.
     *
     * @param  array<string, mixed>  $detail
     */
    private function assertReferenceBelongsToUser(User $user, string $connectedAccountId, array $detail): void
    {
        $owner = $detail['user_id']
            ?? data_get($detail, 'data.user_id')
            ?? $detail['client_unique_id']
            ?? data_get($detail, 'data.client_unique_id');

        if (! is_string($owner) || $owner === '') {
            return;
        }

        if ($owner !== $this->userIds->forUser($user)) {
            throw new ComposioException('The Instagram connection session is invalid or has expired.');
        }
    }

    private function findActiveByIdentity(User $user, string $igUserId, bool $lockForUpdate = false): ?InstagramAccount
    {
        if ($igUserId === '') {
            return null;
        }

        return InstagramAccount::query()
            ->where('user_id', $user->id)
            ->where('ig_user_id', $igUserId)
            ->whereNull('superseded_at')
            ->orderByDesc('id')
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    private function supersedeOtherRows(User $user, string $igUserId, int $keepId): void
    {
        InstagramAccount::query()
            ->where('user_id', $user->id)
            ->where('ig_user_id', $igUserId)
            ->where('id', '<>', $keepId)
            ->whereNull('superseded_at')
            ->update([
                'superseded_at' => now(),
                'superseded_reason' => InstagramAccount::SUPERSEDED_DUPLICATE,
                // A losing row is kept for audit but must stop counting as a connected account.
                'status' => InstagramAccount::STATUS_DISCONNECTED,
                'external_status' => 'SUPERSEDED',
                'last_error' => null,
            ]);
    }

    private function markError(InstagramAccount $account, string $message, ?string $externalStatus = null): InstagramAccount
    {
        $account->fill([
            'status' => InstagramAccount::STATUS_ERROR,
            'last_error' => $this->sanitize($message),
            'external_status' => $externalStatus ?? $account->external_status,
        ])->save();

        return $account->fresh();
    }

    private function revokeQuietly(string $connectedAccountId): void
    {
        try {
            $this->client->revokeConnectedAccount($connectedAccountId);
        } catch (ComposioException $exception) {
            Log::warning('Failed to revoke a duplicate Composio connection', [
                'connected_account_id' => $connectedAccountId,
                'error' => $this->sanitize($exception->getMessage()),
            ]);
        }
    }

    private function pendingKey(User $user): string
    {
        return 'instagram:connect:'.$user->id;
    }

    private function reconnectKey(User $user): string
    {
        return 'instagram:reconnect:'.$user->id;
    }

    private function resolveAuthConfigId(): string
    {
        $configured = config('services.composio.auth_config_id');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $existing = $this->client->listAuthConfigs(self::TOOLKIT_INSTAGRAM);
        $items = $existing['items'] ?? $existing['data'] ?? null;

        if (is_array($items)) {
            foreach ($items as $item) {
                if (is_array($item) && isset($item['id']) && is_string($item['id']) && $item['id'] !== '') {
                    return $item['id'];
                }
            }
        }

        $created = $this->client->createAuthConfig(self::TOOLKIT_INSTAGRAM, self::AUTH_CONFIG_NAME);
        $id = $created['id'] ?? data_get($created, 'auth_config.id');

        if (! is_string($id) || $id === '') {
            throw new ComposioException('Composio returned no auth config for Instagram.');
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function extractConnectedAccountId(array $session): ?string
    {
        $candidates = [
            $session['connected_account_id'] ?? null,
            data_get($session, 'data.connected_account_id'),
            data_get($session, 'data.id'),
            $session['id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function extractExternalStatus(array $detail): string
    {
        $status = $detail['status'] ?? data_get($detail, 'data.status');

        return is_string($status) && $status !== '' ? $status : 'UNKNOWN';
    }

    private function sanitize(string $message): string
    {
        $apiKey = config('services.composio.api_key');

        if (is_string($apiKey) && $apiKey !== '') {
            $message = str_replace($apiKey, '[REDACTED]', $message);
        }

        return mb_substr($message, 0, 2000);
    }

    /**
     * Read the first non-empty string among the given paths.
     *
     * The provider has returned the session fields both at the top level and under `data`; both
     * shapes are accepted rather than betting on one.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $paths
     */
    private function stringAt(array $payload, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = data_get($payload, $path);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
