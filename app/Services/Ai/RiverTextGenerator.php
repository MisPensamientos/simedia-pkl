<?php

namespace App\Services\Ai;

use App\Services\Content\CtaCopy;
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
        $cta = CtaCopy::PROMPT_RULES;

        return <<<PROMPT
You write social media copy in Indonesian for simedia.
Write short, factual copy that a human will review.

Return ONLY a valid JSON object, with no markdown and no extra explanation.
Use these keys when the requested scope includes them:
- headline: string
- supporting_text: string
- cover_category: string, at most 24 characters
- slide_headlines: array of strings, one per slide
- slide_bodies: array of strings, one per slide; the cover may be an empty string
- caption: string
- hashtags: array of strings, each starting with #

Rules:
- Fill every text field the scope asks for. Never leave headline, supporting_text, caption, or hashtags empty.
- Do not invent facts, quotes, numbers, or source names.
- Do not write a `Sumber:` or `(Sumber: ...)` line into the caption; the system adds attribution itself.
- Use `news.title` and `news.summary` as the primary source; add no fact beyond that context.
- Keep the slide count and slide roles: cover, content, then closing.
- Every content slide needs a non-empty headline and body.
- The closing slide needs a non-empty conclusion title and closing text.
- When `locked_fields` lists a field, do not rewrite it; preserve the value in `current`.
- Never write a caption longer than 2200 characters.
{$cta}
PROMPT;
    }
}
