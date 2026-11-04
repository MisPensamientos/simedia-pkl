<?php

namespace App\Services\Composio;

use App\Exceptions\Publishing\ComposioException;
use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Reads an Instagram identity from a connected account.
 *
 * A successful HTTP call is not the same as a readable identity: when the id is missing the
 * resolver fails explicitly rather than storing a half-account.
 */
class InstagramIdentityResolver
{
    public function __construct(
        private readonly ComposioClient $client,
        private readonly ComposioUserIdResolver $userIds,
    ) {}

    /**
     * @return array{ig_user_id: string, username: ?string, profile_picture_url: ?string}
     */
    public function resolve(InstagramAccount $account): array
    {
        $userId = $this->userIds->forAccount($account);

        if ($userId === null) {
            throw new ComposioException('The Instagram account has no owner.');
        }

        return $this->resolveForConnection($account->user, (string) $account->connected_account_id, $userId);
    }

    /**
     * @return array{ig_user_id: string, username: ?string, profile_picture_url: ?string}
     */
    public function resolveForConnection(User $user, string $connectedAccountId, ?string $userId = null): array
    {
        $userId ??= $this->userIds->forUser($user);

        if ($connectedAccountId === '') {
            throw new ComposioException('The connected account reference is empty.');
        }

        try {
            $response = $this->client->getUserInfo(
                'me',
                ['id', 'username', 'profile_picture_url'],
                $connectedAccountId,
                $userId,
            );
        } catch (ComposioException $exception) {
            Log::warning('Instagram identity lookup failed', [
                'connected_account_id' => $connectedAccountId,
                'user_id' => $user->id,
                'status_code' => $exception->statusCode,
            ]);

            throw new ComposioException(
                'The Instagram identity could not be verified: '.$exception->getMessage(),
                statusCode: $exception->statusCode,
                previous: $exception,
            );
        }

        [$igUserId, $username, $profilePictureUrl] = $this->extractIdentity((array) ($response['data'] ?? []));

        if ($igUserId === null || $igUserId === '') {
            throw new ComposioException('The Instagram response carried no user id.');
        }

        return [
            'ig_user_id' => $igUserId,
            'username' => $username,
            'profile_picture_url' => $profilePictureUrl,
        ];
    }

    /**
     * The provider has answered with the identity in three shapes over time; accept all three.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function extractIdentity(array $data): array
    {
        if (isset($data['id'])) {
            return [
                (string) $data['id'],
                isset($data['username']) ? (string) $data['username'] : null,
                isset($data['profile_picture_url']) ? (string) $data['profile_picture_url'] : null,
            ];
        }

        if (isset($data['data']) && is_array($data['data']) && isset($data['data']['id'])) {
            return [
                (string) $data['data']['id'],
                isset($data['data']['username']) ? (string) $data['data']['username'] : null,
                isset($data['data']['profile_picture_url']) ? (string) $data['data']['profile_picture_url'] : null,
            ];
        }

        if (isset($data['data']) && is_string($data['data']) && $data['data'] !== '') {
            return [$data['data'], null, null];
        }

        if (count($data) === 1 && isset($data[0]) && is_string($data[0]) && $data[0] !== '') {
            return [$data[0], null, null];
        }

        return [null, null, null];
    }
}
