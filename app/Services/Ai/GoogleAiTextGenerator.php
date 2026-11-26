<?php

namespace App\Services\Ai;

use App\Services\Content\ContentCopyPrompt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Google AI Studio (Gemini API) text client with fail-fast multi-model fallback,
 * 429/503/timeout cooldown caching, and optional River last-resort fallback.
 */
class GoogleAiTextGenerator
{
    private const TRANSIENT_STATUSES = [429, 500, 502, 503, 504];

    private const COOLDOWN_STATUSES = [429, 502, 503, 504];

    private const MAX_BACKOFF_MS = 15_000;

    private const MAX_RETRY_AFTER_MS = 30_000;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
    {
        $apiKey = config('services.google_ai.api_key');
        $primaryModel = config('services.google_ai.model');
        $baseUrl = config('services.google_ai.base_url');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($primaryModel) || trim($primaryModel) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new RuntimeException('Google AI Studio is not configured on this server.');
        }

        $models = $this->resolveModelOrder(trim($primaryModel));
        $hasRiver = $this->hasRiverFallback();
        $lastException = null;

        foreach ($models as $index => $model) {
            $hasFallback = ($index < count($models) - 1) || $hasRiver;
            $payload = $this->buildPayload($context, $systemPrompt, $temperature, $model);

            try {
                return $this->requestModel(
                    baseUrl: trim($baseUrl),
                    apiKey: trim($apiKey),
                    model: $model,
                    payload: $payload,
                    hasFallback: $hasFallback,
                );
            } catch (RuntimeException $exception) {
                $lastException = $exception;

                if ($this->shouldCooldown($exception->getMessage())) {
                    $this->markModelUnavailable($model);
                }

                if (! $hasFallback || ! $this->isTransientFailure($exception->getMessage())) {
                    throw $exception;
                }
            }
        }

        if ($hasRiver && $lastException instanceof RuntimeException && $this->isTransientFailure($lastException->getMessage())) {
            return $this->requestRiver($context, $systemPrompt, $temperature);
        }

        throw $lastException ?? new RuntimeException('Google AI Studio request failed.');
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function buildPayload(array $context, ?string $systemPrompt, ?float $temperature, string $model): array
    {
        $generationConfig = [
            // 0.4 produced flat, formulaic copy; 0.7 keeps the JSON contract while letting the
            // sentences vary. Classifiers pass a lower temperature explicitly.
            'temperature' => $temperature ?? (float) config('services.google_ai.temperature', 0.7),
            'maxOutputTokens' => 4096,
            'responseMimeType' => 'application/json',
        ];

        $thinkingBudget = config('services.google_ai.thinking_budget', 0);

        // Lite models are non-thinking and reject `thinkingConfig` with HTTP 400.
        if (! $this->isLiteModel($model) && is_numeric($thinkingBudget) && (int) $thinkingBudget >= 0) {
            $generationConfig['thinkingConfig'] = [
                'thinkingBudget' => (int) $thinkingBudget,
            ];
        }

        return [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt ?? ContentCopyPrompt::system()]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
            ]],
            'generationConfig' => $generationConfig,
        ];
    }

    /**
     * Orders configured primary + fallback models, placing any model currently in cooldown last.
     *
     * @return list<string>
     */
    private function resolveModelOrder(string $primaryModel): array
    {
        $configured = [$primaryModel];
        $fallbackRaw = config('services.google_ai.fallback_model');

        if (is_string($fallbackRaw) && trim($fallbackRaw) !== '') {
            foreach (explode(',', $fallbackRaw) as $candidate) {
                $trimmed = trim($candidate);

                if ($trimmed !== '' && ! in_array($trimmed, $configured, true)) {
                    $configured[] = $trimmed;
                }
            }
        }

        if (count($configured) <= 1) {
            return $configured;
        }

        $ready = [];
        $cooling = [];

        foreach ($configured as $model) {
            if ($this->isModelUnavailable($model)) {
                $cooling[] = $model;
            } else {
                $ready[] = $model;
            }
        }

        return [...$ready, ...$cooling];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function requestModel(
        string $baseUrl,
        string $apiKey,
        string $model,
        array $payload,
        bool $hasFallback,
    ): array {
        $url = rtrim($baseUrl, '/').'/models/'.rawurlencode($model).':generateContent';
        $configuredAttempts = max(1, (int) config('services.google_ai.retry_attempts', 4));
        // Fail fast when another model or provider is available behind this one.
        $attempts = $hasFallback ? min(2, $configuredAttempts) : $configuredAttempts;
        $baseDelayMs = max(0, (int) config('services.google_ai.retry_delay_ms', 1500));
        $strippedThinking = false;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout((int) config('services.google_ai.connect_timeout', 8))
                    ->timeout((int) config('services.google_ai.timeout', 20))
                    ->post($url, $payload);
            } catch (ConnectionException) {
                if ($attempt === $attempts) {
                    throw new RuntimeException('Google AI Studio could not be reached.');
                }

                $this->pauseMs($hasFallback ? min(1000, $baseDelayMs) : $this->backoffMs($baseDelayMs, $attempt));

                continue;
            }

            // If a model rejects `thinkingConfig` with HTTP 400, strip it and retry once immediately.
            if ($response->status() === 400
                && ! $strippedThinking
                && isset($payload['generationConfig']['thinkingConfig'])) {
                unset($payload['generationConfig']['thinkingConfig']);
                $strippedThinking = true;
                $attempt--;

                continue;
            }

            // On 429 when a fallback is available, switch immediately (0 retries) instead of waiting.
            if ($response->status() === 429 && $hasFallback) {
                Log::warning('Google AI Studio rate-limited; switching to fallback', [
                    'model' => $model,
                    'status' => 429,
                    'reason' => $this->extractErrorMessage($response),
                ]);

                throw new RuntimeException('Google AI Studio rejected the request (HTTP 429).');
            }

            if (in_array($response->status(), self::TRANSIENT_STATUSES, true) && $attempt < $attempts) {
                $delayMs = $hasFallback
                    ? min(1000, $baseDelayMs)
                    : $this->retryDelayMs($response, $baseDelayMs, $attempt);
                $this->pauseMs($delayMs);

                continue;
            }

            if (! $response->successful()) {
                $reason = $this->extractErrorMessage($response);

                Log::warning('Google AI Studio rejected request', [
                    'model' => $model,
                    'status' => $response->status(),
                    'reason' => $reason,
                ]);

                throw new RuntimeException('Google AI Studio rejected the request (HTTP '.$response->status().').');
            }

            $text = $this->extractText($response);

            if ($text === '') {
                if ($attempt < $attempts) {
                    $this->pauseMs($hasFallback ? min(1000, $baseDelayMs) : $this->backoffMs($baseDelayMs, $attempt));

                    continue;
                }

                throw new RuntimeException('Google AI Studio returned no text.');
            }

            $decoded = $this->decodeJson($text);

            if ($decoded !== null) {
                return $decoded;
            }

            if ($attempt < $attempts) {
                $this->pauseMs($hasFallback ? min(1000, $baseDelayMs) : $this->backoffMs($baseDelayMs, $attempt));

                continue;
            }

            throw new RuntimeException('Google AI Studio returned invalid JSON.');
        }

        throw new RuntimeException('Google AI Studio rejected the request.');
    }

    /**
     * Optional OpenAI-compatible River fallback used only when every Google AI model fails transiently.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function requestRiver(array $context, ?string $systemPrompt, ?float $temperature): array
    {
        $apiKey = trim((string) config('services.river.api_key'));
        $baseUrl = rtrim(trim((string) config('services.river.base_url')), '/');
        $model = trim((string) config('services.river.model'));
        $url = str_ends_with($baseUrl, '/chat/completions') ? $baseUrl : $baseUrl.'/chat/completions';

        $payload = [
            'model' => $model,
            'temperature' => $temperature ?? (float) config('services.google_ai.temperature', 0.7),
            'max_tokens' => 4096,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt ?? ContentCopyPrompt::system()],
                ['role' => 'user', 'content' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
        ];

        $attempts = 2;
        $baseDelayMs = max(0, (int) config('services.google_ai.retry_delay_ms', 1500));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout((int) config('services.river.connect_timeout', 8))
                    ->timeout((int) config('services.river.timeout', 25))
                    ->post($url, $payload);
            } catch (ConnectionException) {
                if ($attempt === $attempts) {
                    throw new RuntimeException('River AI fallback could not be reached.');
                }

                $this->pauseMs(min(1000, $baseDelayMs));

                continue;
            }

            if (in_array($response->status(), self::TRANSIENT_STATUSES, true) && $attempt < $attempts) {
                $this->pauseMs(min(1500, $baseDelayMs));

                continue;
            }

            if (! $response->successful()) {
                Log::warning('River AI fallback rejected request', [
                    'model' => $model,
                    'status' => $response->status(),
                    'reason' => $this->extractErrorMessage($response),
                ]);

                throw new RuntimeException('River AI fallback rejected the request (HTTP '.$response->status().').');
            }

            $content = data_get($response->json(), 'choices.0.message.content');
            $text = is_string($content) ? trim($content) : '';

            if ($text === '') {
                if ($attempt < $attempts) {
                    $this->pauseMs(min(1000, $baseDelayMs));

                    continue;
                }

                throw new RuntimeException('River AI fallback returned no text.');
            }

            $decoded = $this->decodeJson($text);

            if ($decoded !== null) {
                return $decoded;
            }

            if ($attempt < $attempts) {
                $this->pauseMs(min(1000, $baseDelayMs));

                continue;
            }

            throw new RuntimeException('River AI fallback returned invalid JSON.');
        }

        throw new RuntimeException('River AI fallback rejected the request.');
    }

    private function hasRiverFallback(): bool
    {
        $apiKey = config('services.river.api_key');
        $baseUrl = config('services.river.base_url');
        $model = config('services.river.model');

        return is_string($apiKey) && trim($apiKey) !== ''
            && is_string($baseUrl) && trim($baseUrl) !== ''
            && is_string($model) && trim($model) !== '';
    }

    private function extractText(Response $response): string
    {
        $parts = data_get($response->json(), 'candidates.0.content.parts', []);
        $text = is_array($parts)
            ? implode('', array_map(static fn (mixed $part): string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '', $parts))
            : '';

        return trim($text);
    }

    private function extractErrorMessage(Response $response): string
    {
        $message = data_get($response->json(), 'error.message');

        return is_string($message) ? mb_substr(trim($message), 0, 240) : '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $text): ?array
    {
        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
            $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        }

        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function retryDelayMs(Response $response, int $baseDelayMs, int $attempt): int
    {
        $retryAfter = trim((string) $response->header('Retry-After'));

        if ($retryAfter !== '' && ctype_digit($retryAfter)) {
            return min(self::MAX_RETRY_AFTER_MS, max(1, (int) $retryAfter) * 1000);
        }

        return $this->backoffMs($baseDelayMs, $attempt);
    }

    private function backoffMs(int $baseDelayMs, int $attempt): int
    {
        if ($baseDelayMs <= 0) {
            return 0;
        }

        $exponential = $baseDelayMs * (2 ** ($attempt - 1));

        return (int) min(self::MAX_BACKOFF_MS, $exponential);
    }

    private function pauseMs(int $delayMs): void
    {
        if ($delayMs > 0) {
            Sleep::usleep($delayMs * 1000);
        }
    }

    private function isLiteModel(string $model): bool
    {
        return str_contains(strtolower($model), '-lite');
    }

    private function cooldownKey(string $model): string
    {
        return 'google_ai:cooldown:'.strtolower($model);
    }

    private function isModelUnavailable(string $model): bool
    {
        $seconds = (int) config('services.google_ai.rate_limit_cooldown_seconds', 90);

        return $seconds > 0 && Cache::has($this->cooldownKey($model));
    }

    private function markModelUnavailable(string $model): void
    {
        $seconds = (int) config('services.google_ai.rate_limit_cooldown_seconds', 90);

        if ($seconds > 0) {
            Cache::put($this->cooldownKey($model), true, $seconds);
        }
    }

    private function shouldCooldown(string $message): bool
    {
        if (str_contains($message, 'could not be reached')) {
            return true;
        }

        foreach (self::COOLDOWN_STATUSES as $status) {
            if (str_contains($message, "HTTP {$status}")) {
                return true;
            }
        }

        return false;
    }

    private function isTransientFailure(string $message): bool
    {
        if (str_contains($message, 'could not be reached')
            || str_contains($message, 'returned no text')
            || str_contains($message, 'invalid JSON')) {
            return true;
        }

        foreach (self::TRANSIENT_STATUSES as $status) {
            if (str_contains($message, "HTTP {$status}")) {
                return true;
            }
        }

        return false;
    }
}
