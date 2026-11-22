<?php

namespace App\Services\Templates;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Reads a reference design and returns the strict layout config the custom renderer uses.
 *
 * The model's answer is treated as untrusted input: every number is clamped, every colour is
 * checked, and a malformed answer becomes a clean provider error instead of a broken canvas.
 */
class TemplateDesignAnalyzer
{
    private const DEFAULTS = [
        'frames' => ['cover' => null, 'content' => null, 'cta' => null],
        'colors' => [
            'accent' => 'oklch(0.61 0.134 161)',
            'tag' => 'oklch(0.35 0.09 161)',
            'ink' => 'oklch(0.98 0 0)',
            'footer' => 'oklch(0.27 0.06 161 / 55%)',
            'scrim' => 'linear-gradient(to top, rgba(0,0,0,0.92), rgba(0,0,0,0))',
            'scrimOpacity' => 80,
        ],
        'layout' => ['verticalAlign' => 'bottom', 'textAlign' => 'left', 'paddingX' => 8, 'paddingY' => 12],
        'slots' => ['category' => true, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => false],
    ];

    /**
     * @return array{name: string, config: array<string, mixed>}
     */
    public function analyze(UploadedFile $image): array
    {
        $apiKey = config('services.google_ai.api_key');
        $model = config('services.google_ai.model');
        $baseUrl = config('services.google_ai.base_url');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($model) || trim($model) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new RuntimeException('The vision provider is not configured.');
        }

        $mime = @mime_content_type($image->getRealPath()) ?: '';
        $size = @getimagesize($image->getRealPath());

        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) || $size === false) {
            throw new RuntimeException('The reference must be a PNG, JPG, or WebP image.');
        }

        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => $this->prompt()],
                    ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode((string) file_get_contents($image->getRealPath()))]],
                ],
            ]],
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => 1200,
                'responseMimeType' => 'application/json',
            ],
        ];

        try {
            $response = Http::withHeaders(['x-goog-api-key' => trim($apiKey)])
                ->acceptJson()
                ->asJson()
                ->connectTimeout((int) config('services.google_ai.connect_timeout', 15))
                ->timeout((int) config('services.google_ai.timeout', 120))
                ->post(
                    rtrim($baseUrl, '/').'/models/'.rawurlencode(trim($model)).':generateContent',
                    $payload,
                );
        } catch (Throwable) {
            throw new RuntimeException('The vision provider could not be reached.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('The vision provider rejected the request (HTTP '.$response->status().').');
        }

        $parts = data_get($response->json(), 'candidates.0.content.parts', []);
        $text = is_array($parts)
            ? implode('', array_map(static fn (mixed $part): string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '', $parts))
            : '';
        $text = trim($text);

        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
            $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        }

        $decoded = json_decode(trim($text), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('The vision provider returned invalid JSON.');
        }

        return [
            'name' => is_string($decoded['name'] ?? null) && trim($decoded['name']) !== ''
                ? mb_substr(trim($decoded['name']), 0, 80)
                : 'Custom template',
            'config' => $this->normalize($decoded),
        ];
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    public function normalize(array $answer): array
    {
        $colors = is_array($answer['colors'] ?? null) ? $answer['colors'] : [];
        $layout = is_array($answer['layout'] ?? null) ? $answer['layout'] : [];
        $slots = is_array($answer['slots'] ?? null) ? $answer['slots'] : [];
        $frames = is_array($answer['frames'] ?? null) ? $answer['frames'] : [];

        $normalizedColors = self::DEFAULTS['colors'];

        foreach (['accent', 'tag', 'ink', 'footer', 'scrim'] as $key) {
            $value = $colors[$key] ?? null;

            if (is_string($value) && $this->validColor($value)) {
                $normalizedColors[$key] = $value;
            }
        }

        $normalizedColors['scrimOpacity'] = $this->clampInt($colors['scrimOpacity'] ?? 80, 0, 100);

        $normalizedLayout = self::DEFAULTS['layout'];
        $vertical = $layout['verticalAlign'] ?? null;
        $horizontal = $layout['textAlign'] ?? null;

        if (in_array($vertical, ['top', 'center', 'bottom'], true)) {
            $normalizedLayout['verticalAlign'] = $vertical;
        }

        if (in_array($horizontal, ['left', 'center'], true)) {
            $normalizedLayout['textAlign'] = $horizontal;
        }

        $normalizedLayout['paddingX'] = $this->clampInt($layout['paddingX'] ?? 8, 4, 14);
        $normalizedLayout['paddingY'] = $this->clampInt($layout['paddingY'] ?? 12, 6, 24);

        $normalizedSlots = self::DEFAULTS['slots'];

        foreach (array_keys($normalizedSlots) as $key) {
            if (array_key_exists($key, $slots)) {
                $normalizedSlots[$key] = (bool) $slots[$key];
            }
        }

        $normalizedFrames = self::DEFAULTS['frames'];

        foreach (array_keys($normalizedFrames) as $key) {
            $frame = $frames[$key] ?? null;

            if (is_string($frame) && str_starts_with($frame, '/storage/media/templates/')) {
                $normalizedFrames[$key] = $frame;
            }
        }

        return [
            'frames' => $normalizedFrames,
            'colors' => $normalizedColors,
            'layout' => $normalizedLayout,
            'slots' => $normalizedSlots,
        ];
    }

    private function validColor(string $value): bool
    {
        return preg_match('/^#[0-9a-f]{3,8}$/i', $value) === 1
            || str_starts_with($value, 'oklch(')
            || str_starts_with($value, 'linear-gradient(')
            || str_starts_with($value, 'radial-gradient(');
    }

    private function clampInt(mixed $value, int $min, int $max): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $min;
    }

    private function prompt(): string
    {
        return <<<'PROMPT'
Analyze this social-media template reference image. Return ONLY JSON with:
{"name":"short template name","colors":{"accent":"css color","tag":"css color","ink":"css color","footer":"css color","scrim":"css gradient","scrimOpacity":0-100},"layout":{"verticalAlign":"top|center|bottom","textAlign":"left|center","paddingX":4-14,"paddingY":6-24},"slots":{"category":true,"headline":true,"opening":true,"handle":true,"source":true}}
Use safe CSS colors, keep text readable, and do not include markdown or commentary.
PROMPT;
    }
}
