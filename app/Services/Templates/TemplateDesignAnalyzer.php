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
    private readonly TemplateHtmlSanitizer $sanitizer;

    public function __construct(?TemplateHtmlSanitizer $sanitizer = null)
    {
        $this->sanitizer = $sanitizer ?? new TemplateHtmlSanitizer;
    }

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
        'slots' => ['category' => true, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => true],
    ];

    /**
     * @return array{name: string, config: array<string, mixed>}
     */
    public function analyze(UploadedFile $image, ?array $requestedSlots = null): array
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
                    ['text' => $this->prompt($requestedSlots)],
                    ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode((string) file_get_contents($image->getRealPath()))]],
                ],
            ]],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 4096,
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
            'config' => $this->normalize($decoded, $requestedSlots),
        ];
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    public function refine(string $html, string $css, string $instruction, ?array $requestedSlots = null): array
    {
        $apiKey = config('services.google_ai.api_key');
        $model = config('services.google_ai.model');
        $baseUrl = config('services.google_ai.base_url');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($model) || trim($model) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new RuntimeException('The vision provider is not configured.');
        }

        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $this->refinePrompt($html, $css, $instruction, $requestedSlots)]],
            ]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4096, 'responseMimeType' => 'application/json'],
        ];

        try {
            $response = Http::withHeaders(['x-goog-api-key' => trim($apiKey)])
                ->acceptJson()
                ->asJson()
                ->connectTimeout((int) config('services.google_ai.connect_timeout', 15))
                ->timeout((int) config('services.google_ai.timeout', 120))
                ->post(rtrim($baseUrl, '/').'/models/'.rawurlencode(trim($model)).':generateContent', $payload);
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

        return $this->htmlConfig($decoded, $requestedSlots);
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    public function normalize(array $answer, ?array $requestedSlots = null): array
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

        $normalized = [
            'frames' => $normalizedFrames,
            'colors' => $normalizedColors,
            'layout' => $normalizedLayout,
            'slots' => $normalizedSlots,
        ];

        if (is_string($answer['html'] ?? null) && is_string($answer['css'] ?? null)) {
            return array_merge($normalized, $this->htmlConfig($answer, $requestedSlots));
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array{html: string, css: string, slots: array<string, bool>}
     */
    private function htmlConfig(array $answer, ?array $requestedSlots = null): array
    {
        $html = $this->sanitizer->sanitizeHtml(is_string($answer['html'] ?? null) ? $answer['html'] : '');
        $css = $this->sanitizer->sanitizeAndScopeCss(is_string($answer['css'] ?? null) ? $answer['css'] : '');

        $detected = $this->sanitizer->detectSlots($html);
        $slots = [];

        foreach ($detected as $key => $found) {
            $slots[$key] = ($requestedSlots[$key] ?? true) && $found;
        }

        return [
            'html' => $html,
            'css' => $css,
            'slots' => $slots,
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

    private function prompt(?array $requestedSlots = null): string
    {
        $placeholders = $this->placeholderInstruction($requestedSlots);

        return <<<PROMPT
Analyze this social-media template reference image. Return ONLY JSON:
{"name":"short template name","html":"a safe HTML overlay using only div/span/p/h1-h3/header/footer/section/svg/path/rect/circle/polygon/line","css":"CSS scoped inside .simedia-tpl-overlay"}
Reconstruct the reference as layered elements: when the image has a dark outer panel AND a separate inner card (for example a navy panel with a royal-blue card and rounded corners), create both layers as separate elements with the exact colors, borders, and radii; never merge them into one block. Match exact element placement (badge above/below the card, quote marks in the correct corners, handle left/center/right). Match exact headline, body, badge, and badge-text contrast. The photo area must stay transparent; do not paint a solid background over the whole canvas. Use cqw and % units. Multiply headline text with var(--simedia-headline-scale, 1) and body text with var(--simedia-body-scale, 1). {$placeholders} Put data-hide-if-empty on optional elements. Wrap every placeholder in its own element and never put pointer-events: none on text elements. Mark the main visual layers with data-part=\"panel\", data-part=\"card\", or data-part=\"ornament\". Never use script, external images, external fonts, @import, or url(http...).
PROMPT;
    }

    private function refinePrompt(string $html, string $css, string $instruction, ?array $requestedSlots = null): string
    {
        $placeholders = $this->placeholderInstruction($requestedSlots);

        return 'Refine this social-media template while preserving safe HTML/CSS, transparent photo area, cqw/% units, scale variables, and data-hide-if-empty. '.$placeholders.' Return ONLY JSON {"html":"...","css":"..."}. User instruction: '.trim($instruction)."\n\nHTML:\n".$html."\n\nCSS:\n".$css;
    }

    private function placeholderInstruction(?array $requestedSlots): string
    {
        $all = ['category', 'headline', 'opening', 'handle', 'source'];
        $enabled = array_values(array_filter($all, static fn (string $slot): bool => ($requestedSlots[$slot] ?? true) !== false));
        $disabled = array_values(array_diff($all, $enabled));
        $line = 'You MUST include EVERY ONE of these placeholders in the HTML: '.implode(', ', array_map(static fn (string $slot): string => '{{'.$slot.'}}', $enabled)).'.';

        if (in_array('source', $enabled, true)) {
            $line .= ' If {{source}} is not visible in the reference, place it cleanly at the top-right corner.';
        }

        if ($disabled !== []) {
            $line .= ' Never include '.implode(', ', array_map(static fn (string $slot): string => '{{'.$slot.'}}', $disabled)).'.';
        }

        return $line;
    }
}
