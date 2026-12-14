<?php

namespace App\Services\Composio;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Exceptions\Publishing\ComposioExecutionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The only HTTP boundary to the Composio Platform API.
 *
 * No credential is stored here: the key is read from config and never appears in an exception
 * message or a log line. Ported from `narvia-v1/app/Services/Composio/ComposioClient.php`.
 */
class ComposioClient
{
    private string $apiKey;

    private string $baseUrl;

    private string $toolVersion;

    private int $timeout;

    public function __construct()
    {
        $this->apiKey = (string) config('services.composio.api_key', '');
        $this->baseUrl = rtrim((string) config('services.composio.base_url', 'https://backend.composio.dev'), '/');
        $this->toolVersion = (string) config('services.composio.tool_version', '20260915_00');
        $this->timeout = (int) config('services.composio.timeout', 120);
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{successful: bool, data: array<string, mixed>, log_id: ?string}
     */
    public function executeTool(
        string $toolSlug,
        array $arguments,
        string $connectedAccountId,
        string $userId,
    ): array {
        if ($this->apiKey === '') {
            throw new ComposioExecutionException('Publishing is not configured on this server.');
        }

        if ($connectedAccountId === '' || $userId === '') {
            throw new ComposioExecutionException(
                'Publishing per account needs a connected_account_id and a user_id.'
            );
        }

        $response = $this->send('POST', "/api/v3.1/tools/execute/{$toolSlug}", [], [
            'connected_account_id' => $connectedAccountId,
            'user_id' => $userId,
            'version' => $this->toolVersion,
            'arguments' => $arguments,
        ]);

        if (! (bool) ($response['successful'] ?? false)) {
            $error = $response['error'] ?? 'Execution unsuccessful';

            if (is_array($error)) {
                $error = $error['message'] ?? json_encode($error);
            }

            throw new ComposioExecutionException(
                'Composio reported tool ['.$toolSlug.'] as failed: '.$this->sanitize((string) $error),
                logId: isset($response['log_id']) ? (string) $response['log_id'] : null,
            );
        }

        return [
            'successful' => true,
            'data' => (array) ($response['data'] ?? []),
            'log_id' => isset($response['log_id']) ? (string) $response['log_id'] : null,
        ];
    }

    /**
     * @param  list<string>  $metrics
     * @return array<string, mixed>
     */
    public function getIgMediaInsights(
        string $igMediaId,
        array $metrics,
        string $connectedAccountId,
        string $userId,
    ): array {
        return $this->executeTool(
            'INSTAGRAM_GET_IG_MEDIA_INSIGHTS',
            [
                'ig_media_id' => $igMediaId,
                'metric' => $metrics,
                'period' => 'lifetime',
            ],
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @param  list<string>  $metrics
     * @return array<string, mixed>
     */
    public function getUserInsights(
        string $igUserId,
        array $metrics,
        string $connectedAccountId,
        string $userId,
        string $period = 'day',
        ?string $metricType = null,
        ?int $since = null,
        ?int $until = null,
    ): array {
        $arguments = [
            'ig_user_id' => $igUserId,
            'metric' => $metrics,
            'period' => $period,
        ];

        if ($metricType !== null && $metricType !== '') {
            $arguments['metric_type'] = $metricType;
        }

        if ($since !== null) {
            $arguments['since'] = $since;
        }

        if ($until !== null) {
            $arguments['until'] = $until;
        }

        return $this->executeTool(
            'INSTAGRAM_GET_USER_INSIGHTS',
            $arguments,
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public function getIgUserMedia(
        string $igUserId,
        string $connectedAccountId,
        string $userId,
        int $limit = 25,
        ?string $after = null,
        array $fields = [
            'id',
            'caption',
            'media_type',
            'media_product_type',
            'media_url',
            'thumbnail_url',
            'permalink',
            'timestamp',
            'like_count',
            'comments_count',
        ],
    ): array {
        $arguments = [
            'ig_user_id' => $igUserId,
            'fields' => implode(',', $fields),
            'limit' => max(1, min(100, $limit)),
        ];

        if ($after !== null && $after !== '') {
            $arguments['after'] = $after;
        }

        return $this->executeTool(
            'INSTAGRAM_GET_IG_USER_MEDIA',
            $arguments,
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public function getUserInfo(string $igUserId, array $fields, string $connectedAccountId, string $userId): array
    {
        $arguments = ['ig_user_id' => $igUserId];

        if ($fields !== []) {
            $arguments['fields'] = implode(',', $fields);
        }

        return $this->executeTool('INSTAGRAM_GET_USER_INFO', $arguments, $connectedAccountId, $userId);
    }

    /**
     * @param  array<string, mixed>  $mediaParams
     * @return array<string, mixed>
     */
    public function postIgUserMedia(string $igUserId, array $mediaParams, string $connectedAccountId, string $userId): array
    {
        return $this->executeTool(
            'INSTAGRAM_POST_IG_USER_MEDIA',
            array_merge(['ig_user_id' => $igUserId], $mediaParams),
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getPostStatus(string $creationId, string $connectedAccountId, string $userId): array
    {
        return $this->executeTool(
            'INSTAGRAM_GET_POST_STATUS',
            ['creation_id' => $creationId],
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @param  array<string, mixed>  $mediaParams
     * @return array<string, mixed>
     */
    public function postIgUserCarousel(string $igUserId, array $mediaParams, string $connectedAccountId, string $userId): array
    {
        return $this->executeTool(
            'INSTAGRAM_CREATE_CAROUSEL_CONTAINER',
            array_merge(['ig_user_id' => $igUserId], $mediaParams),
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getIgMedia(
        string $igMediaId,
        string $connectedAccountId,
        string $userId,
        array $fields = ['id', 'permalink', 'shortcode', 'media_type', 'media_product_type'],
    ): array {
        return $this->executeTool(
            'INSTAGRAM_GET_IG_MEDIA',
            ['ig_media_id' => $igMediaId, 'fields' => implode(',', $fields)],
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function postIgUserMediaPublish(
        string $igUserId,
        string $creationId,
        string $connectedAccountId,
        string $userId,
        int $maxWaitSeconds = 90,
    ): array {
        return $this->executeTool(
            'INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH',
            [
                'ig_user_id' => $igUserId,
                'creation_id' => $creationId,
                'max_wait_seconds' => $maxWaitSeconds,
            ],
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function createLinkSession(
        string $authConfigId,
        string $userId,
        ?string $callbackUrl = null,
        bool $allowMultiple = true,
    ): array {
        $payload = [
            'auth_config_id' => $authConfigId,
            'user_id' => $userId,
        ];

        if ($callbackUrl !== null && $callbackUrl !== '') {
            $payload['callback_url'] = $callbackUrl;
        }

        if ($allowMultiple) {
            $payload['allow_multiple'] = true;
        }

        return $this->send('POST', '/api/v3.1/connected_accounts/link', [], $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function getConnectedAccount(string $connectedAccountId): array
    {
        return $this->send('GET', "/api/v3.1/connected_accounts/{$connectedAccountId}");
    }

    /**
     * @return array<string, mixed>
     */
    public function listAuthConfigs(?string $toolkitSlug = null): array
    {
        $query = $toolkitSlug !== null && $toolkitSlug !== '' ? ['toolkit_slug' => $toolkitSlug] : [];

        return $this->send('GET', '/api/v3.1/auth_configs', $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function createAuthConfig(string $toolkitSlug, string $name): array
    {
        return $this->send('POST', '/api/v3.1/auth_configs', [], [
            'toolkit' => ['slug' => $toolkitSlug],
            'name' => $name,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function revokeConnectedAccount(string $connectedAccountId): array
    {
        return $this->send('POST', "/api/v3.1/connected_accounts/{$connectedAccountId}/revoke");
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteConnectedAccount(string $connectedAccountId): array
    {
        return $this->send('DELETE', "/api/v3.1/connected_accounts/{$connectedAccountId}");
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $query = [], ?array $payload = null): array
    {
        if ($this->apiKey === '') {
            throw new ComposioConnectionException('Connecting an account is not configured on this server.');
        }

        $url = $this->baseUrl.$path;

        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        try {
            $pending = Http::withHeaders([
                'x-api-key' => $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout($this->timeout);

            $response = $payload === null
                ? $pending->send($method, $url)
                : $pending->send($method, $url, ['json' => $payload]);
        } catch (Throwable $exception) {
            $message = $this->sanitize($exception->getMessage());
            Log::error("Composio request failed [{$method} {$path}]: {$message}");

            throw new ComposioConnectionException("Could not reach Composio: {$message}", previous: $exception);
        }

        $status = $response->status();
        $body = $response->json();

        if (! $response->successful() || ! is_array($body)) {
            $message = is_array($body) && isset($body['error'])
                ? (is_array($body['error']) ? ($body['error']['message'] ?? json_encode($body['error'])) : (string) $body['error'])
                : "HTTP {$status}: ".($response->body() ?: 'Empty response');

            $message = $this->sanitize((string) $message);
            Log::warning("Composio request non-2xx [{$method} {$path}]: {$message}");

            throw new ComposioConnectionException(
                "Composio request [{$method} {$path}] failed: {$message}",
                statusCode: $status,
            );
        }

        return $body;
    }

    private function sanitize(string $message): string
    {
        if ($this->apiKey !== '') {
            $message = str_replace($this->apiKey, '[REDACTED]', $message);
        }

        return mb_substr($message, 0, 2000);
    }
}
