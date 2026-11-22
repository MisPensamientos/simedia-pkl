<?php

namespace App\Services\Ai;

use App\Services\Content\ContentCopyPrompt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Google AI Studio (Gemini API) text client. */
final class GoogleAiTextGenerator
{
    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function generate(array $context, ?string $systemPrompt = null): array
    {
        $apiKey = config('services.google_ai.api_key');
        $model = config('services.google_ai.model');
        $baseUrl = config('services.google_ai.base_url');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($model) || trim($model) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new RuntimeException('Google AI Studio is not configured on this server.');
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt ?? ContentCopyPrompt::system()]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
            ]],
            'generationConfig' => [
                // 0.4 produced flat, formulaic copy; 0.7 keeps the JSON contract while letting the
                // sentences vary. The schema is enforced by `responseMimeType`, not by low temperature.
                'temperature' => (float) config('services.google_ai.temperature', 0.7),
                'maxOutputTokens' => 3000,
                'responseMimeType' => 'application/json',
            ],
        ];

        $url = rtrim((string) $baseUrl, '/').'/models/'.rawurlencode(trim((string) $model)).':generateContent';
        $attempts = max(1, (int) config('services.google_ai.retry_attempts', 2));
        $delayMs = max(0, (int) config('services.google_ai.retry_delay_ms', 500));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => trim((string) $apiKey)])
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout((int) config('services.google_ai.connect_timeout', 15))
                    ->timeout((int) config('services.google_ai.timeout', 120))
                    ->post($url, $payload);
            } catch (ConnectionException) {
                if ($attempt === $attempts) {
                    throw new RuntimeException('Google AI Studio could not be reached.');
                }

                usleep($delayMs * 1000 * $attempt);

                continue;
            }

            if (in_array($response->status(), [429, 503], true) && $attempt < $attempts) {
                usleep($delayMs * 1000 * $attempt);

                continue;
            }

            break;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Google AI Studio rejected the request (HTTP '.$response->status().').');
        }

        $parts = data_get($response->json(), 'candidates.0.content.parts', []);
        $text = is_array($parts)
            ? implode('', array_map(static fn (mixed $part): string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '', $parts))
            : '';

        if (trim($text) === '') {
            throw new RuntimeException('Google AI Studio returned no text.');
        }

        $text = trim($text);

        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
            $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        }

        $decoded = json_decode(trim($text), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Google AI Studio returned invalid JSON.');
        }

        return $decoded;
    }
}
