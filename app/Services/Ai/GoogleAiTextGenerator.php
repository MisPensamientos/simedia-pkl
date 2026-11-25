<?php

namespace App\Services\Ai;

use App\Services\Content\ContentCopyPrompt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/** Google AI Studio (Gemini API) text client with exponential backoff and optional fallback model. */
class GoogleAiTextGenerator
{
    private const TRANSIENT_STATUSES = [429, 500, 502, 503, 504];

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

        $generationConfig = [
            // 0.4 produced flat, formulaic copy; 0.7 keeps the JSON contract while letting the
            // sentences vary. Classifiers pass a lower temperature explicitly.
            'temperature' => $temperature ?? (float) config('services.google_ai.temperature', 0.7),
            'maxOutputTokens' => 4096,
            'responseMimeType' => 'application/json',
        ];

        $thinkingBudget = config('services.google_ai.thinking_budget', 0);

        if (is_numeric($thinkingBudget) && (int) $thinkingBudget >= 0) {
            $generationConfig['thinkingConfig'] = [
                'thinkingBudget' => (int) $thinkingBudget,
            ];
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt ?? ContentCopyPrompt::system()]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
            ]],
            'generationConfig' => $generationConfig,
        ];

        $models = [trim($primaryModel)];
        $fallbackModel = config('services.google_ai.fallback_model');
        if (is_string($fallbackModel) && trim($fallbackModel) !== '' && trim($fallbackModel) !== $models[0]) {
            $models[] = trim($fallbackModel);
        }

        $lastException = null;

        foreach ($models as $index => $model) {
            try {
                return $this->requestModel(
                    baseUrl: trim($baseUrl),
                    apiKey: trim($apiKey),
                    model: $model,
                    payload: $payload,
                );
            } catch (RuntimeException $exception) {
                $lastException = $exception;
                $hasFallback = $index < count($models) - 1;

                if (! $hasFallback || ! $this->isTransientFailure($exception->getMessage())) {
                    throw $exception;
                }
            }
        }

        throw $lastException ?? new RuntimeException('Google AI Studio request failed.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function requestModel(string $baseUrl, string $apiKey, string $model, array $payload): array
    {
        $url = rtrim($baseUrl, '/').'/models/'.rawurlencode($model).':generateContent';
        $attempts = max(1, (int) config('services.google_ai.retry_attempts', 4));
        $baseDelayMs = max(0, (int) config('services.google_ai.retry_delay_ms', 1500));
        $response = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout((int) config('services.google_ai.connect_timeout', 15))
                    ->timeout((int) config('services.google_ai.timeout', 45))
                    ->post($url, $payload);
            } catch (ConnectionException) {
                if ($attempt === $attempts) {
                    throw new RuntimeException('Google AI Studio could not be reached.');
                }

                $this->pauseMs($this->backoffMs($baseDelayMs, $attempt));

                continue;
            }

            if (in_array($response->status(), self::TRANSIENT_STATUSES, true) && $attempt < $attempts) {
                $this->pauseMs($this->retryDelayMs($response, $baseDelayMs, $attempt));

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException('Google AI Studio rejected the request (HTTP '.$response->status().').');
            }

            $text = $this->extractText($response);

            if ($text === '') {
                if ($attempt < $attempts) {
                    $this->pauseMs($this->backoffMs($baseDelayMs, $attempt));

                    continue;
                }

                throw new RuntimeException('Google AI Studio returned no text.');
            }

            $decoded = $this->decodeJson($text);

            if ($decoded !== null) {
                return $decoded;
            }

            if ($attempt < $attempts) {
                $this->pauseMs($this->backoffMs($baseDelayMs, $attempt));

                continue;
            }

            throw new RuntimeException('Google AI Studio returned invalid JSON.');
        }

        throw new RuntimeException('Google AI Studio rejected the request.');
    }

    private function extractText(Response $response): string
    {
        $parts = data_get($response->json(), 'candidates.0.content.parts', []);
        $text = is_array($parts)
            ? implode('', array_map(static fn (mixed $part): string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '', $parts))
            : '';

        return trim($text);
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
