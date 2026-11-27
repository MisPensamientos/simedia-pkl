<?php

namespace App\Services\Ai;

use App\Services\Content\ContentCopyPrompt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Generates structured JSON copy through the OpenAI-compatible 9router gateway.
 *
 * Keeps retries and backoff for transient 429/5xx/timeout responses without ever exposing
 * credentials in exceptions or logs.
 */
class GoogleAiTextGenerator
{
    /** @var list<int> */
    private const TRANSIENT_STATUSES = [429, 502, 503, 504];

    private const MAX_RETRY_AFTER_MS = 30_000;

    public function activeProvider(): string
    {
        return '9router';
    }

    public function activeModel(): ?string
    {
        $model = config('services.ninerouter.model');

        return is_string($model) && trim($model) !== '' ? trim($model) : null;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
    {
        $apiKey = config('services.ninerouter.api_key');
        $baseUrl = config('services.ninerouter.base_url');
        $model = config('services.ninerouter.model');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === ''
            || ! is_string($model) || trim($model) === '') {
            throw new RuntimeException('AI text provider is not configured on this server.');
        }

        $apiKey = trim($apiKey);
        $baseUrl = rtrim(trim($baseUrl), '/');
        $model = trim($model);
        $url = str_ends_with($baseUrl, '/chat/completions') ? $baseUrl : $baseUrl.'/chat/completions';

        $payload = [
            'model' => $model,
            'temperature' => $temperature ?? (float) config('services.ninerouter.temperature', 0.7),
            'max_tokens' => 4096,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt ?? ContentCopyPrompt::system()],
                ['role' => 'user', 'content' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
        ];

        $attempts = max(1, (int) config('services.ninerouter.retry_attempts', 3));
        $baseDelayMs = max(0, (int) config('services.ninerouter.retry_delay_ms', 500));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout((int) config('services.ninerouter.connect_timeout', 15))
                    ->timeout((int) config('services.ninerouter.timeout', 120))
                    ->post($url, $payload);
            } catch (ConnectionException) {
                if ($attempt === $attempts) {
                    throw new RuntimeException('The AI text provider could not be reached.');
                }

                $this->pauseMs(min(1500, $baseDelayMs * $attempt));

                continue;
            }

            if (in_array($response->status(), self::TRANSIENT_STATUSES, true) && $attempt < $attempts) {
                $delay = $this->retryAfterMs($response) ?? min(3000, $baseDelayMs * $attempt);
                $this->pauseMs($delay);

                continue;
            }

            if (! $response->successful()) {
                Log::warning('9router AI rejected request', [
                    'model' => $model,
                    'status' => $response->status(),
                    'reason' => $this->extractErrorMessage($response),
                ]);

                throw new RuntimeException('The AI text provider rejected the request (HTTP '.$response->status().').');
            }

            $content = data_get($response->json(), 'choices.0.message.content');
            $text = is_string($content) ? trim($content) : '';

            if ($text === '') {
                if ($attempt < $attempts) {
                    $this->pauseMs(min(1000, $baseDelayMs));

                    continue;
                }

                throw new RuntimeException('The AI text provider returned no text.');
            }

            $decoded = $this->decodeJson($text);

            if ($decoded !== null) {
                return $decoded;
            }

            if ($attempt < $attempts) {
                $this->pauseMs(min(1000, $baseDelayMs));

                continue;
            }

            throw new RuntimeException('The AI text provider returned invalid JSON.');
        }

        throw new RuntimeException('The AI text provider rejected the request.');
    }

    private function retryAfterMs(Response $response): ?int
    {
        $header = trim((string) $response->header('Retry-After'));

        if ($header === '' || ! is_numeric($header)) {
            return null;
        }

        $ms = (int) round(((float) $header) * 1000);

        return max(0, min(self::MAX_RETRY_AFTER_MS, $ms));
    }

    private function pauseMs(int $milliseconds): void
    {
        if ($milliseconds <= 0) {
            return;
        }

        Sleep::usleep($milliseconds * 1000);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $text): ?array
    {
        $candidate = trim($text);

        if (str_starts_with($candidate, '```')) {
            $candidate = preg_replace('/^```(?:json)?\s*/i', '', $candidate) ?? $candidate;
            $candidate = preg_replace('/\s*```$/', '', $candidate) ?? $candidate;
            $candidate = trim($candidate);
        }

        $decoded = json_decode($candidate, true);

        if (is_array($decoded)) {
            return $decoded;
        }

        $start = strpos($candidate, '{');
        $end = strrpos($candidate, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($candidate, $start, $end - $start + 1), true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function extractErrorMessage(Response $response): string
    {
        $message = data_get($response->json(), 'error.message');

        return is_string($message) && trim($message) !== ''
            ? mb_substr(trim($message), 0, 300)
            : mb_substr(trim($response->body()), 0, 300);
    }
}
