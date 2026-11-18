<?php

namespace App\Services\Ai;

use App\Services\Content\ContentCopyPrompt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * River.ai text client.
 *
 * Credentials are read from config only; this class never writes the key into an exception, a log
 * line, or a response. Ported from `narvia-v1/app/Services/Ai/RiverTextGenerator.php`.
 */
class RiverTextGenerator
{
    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function generate(array $context, ?string $systemPrompt = null): array
    {
        $apiKey = config('services.river.api_key');
        $model = config('services.river.model');
        $baseUrl = config('services.river.base_url');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($model) || trim($model) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new RuntimeException('AI is not configured on this server.');
        }

        $payload = [
            'model' => $model,
            'messages' => [
                // A caller with its own instructions (the post classifier) passes them; writing copy
                // is the default so every existing caller is unchanged.
                ['role' => 'system', 'content' => $systemPrompt ?? $this->systemPrompt()],
                ['role' => 'user', 'content' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
            'temperature' => 0.4,
            'max_tokens' => 3000,
        ];

        $attempts = max(1, (int) config('services.river.retry_attempts', 3));
        $delayMs = max(0, (int) config('services.river.retry_delay_ms', 500));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withToken(trim($apiKey))
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout((int) config('services.river.connect_timeout', 15))
                    ->timeout((int) config('services.river.timeout', 30))
                    ->post(rtrim($baseUrl, '/').'/chat/completions', $payload);
            } catch (ConnectionException) {
                if ($attempt === $attempts) {
                    throw new RuntimeException('The AI provider could not be reached.');
                }

                usleep($delayMs * 1000 * $attempt);

                continue;
            }

            if ($response->status() === 503 && $attempt < $attempts) {
                usleep($delayMs * 1000 * $attempt);

                continue;
            }

            break;
        }

        if (! $response->successful()) {
            throw new RuntimeException('The AI provider rejected the request (HTTP '.$response->status().').');
        }

        $content = data_get($response->json(), 'choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('The AI provider returned no text.');
        }

        return $this->decodeJson($content);
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJson(string $content): array
    {
        $content = trim($content);

        if (str_starts_with($content, '```')) {
            $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?? $content;
            $content = preg_replace('/\s*```$/', '', $content) ?? $content;
        }

        $decoded = json_decode(trim($content), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('The AI provider returned invalid JSON.');
        }

        return $decoded;
    }

    protected function systemPrompt(): string
    {
        return ContentCopyPrompt::system();
    }
}
