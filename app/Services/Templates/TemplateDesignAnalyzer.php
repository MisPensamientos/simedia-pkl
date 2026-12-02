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
     * @return array{name: string, config: array<string, mixed>, logo_detected: bool}
     */
    public function analyze(UploadedFile $image, ?array $requestedSlots = null, ?string $role = null): array
    {
        $this->assertVisionConfigured();

        $mime = @mime_content_type($image->getRealPath()) ?: '';
        $size = @getimagesize($image->getRealPath());

        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) || $size === false) {
            throw new RuntimeException('The reference must be a PNG, JPG, or WebP image.');
        }

        $text = $this->requestVision(
            prompt: $this->prompt($requestedSlots, $role),
            mime: $mime,
            base64Image: base64_encode((string) file_get_contents($image->getRealPath())),
            temperature: 0.15,
            errorContext: 'request',
        );

        $decoded = $this->decodeJson($text, 'The vision provider returned invalid JSON.');

        $name = is_string($decoded['name'] ?? null) && trim($decoded['name']) !== ''
            ? mb_substr(trim($decoded['name']), 0, 80)
            : 'Custom template';
        $config = $this->normalize($decoded, $requestedSlots);
        $missing = array_keys(array_filter(
            $requestedSlots ?? self::DEFAULTS['slots'],
            static fn (bool $on, string $key): bool => $on && ! ($config['slots'][$key] ?? false),
            ARRAY_FILTER_USE_BOTH,
        ));
        $issues = $this->structuralIssues(
            (string) ($config['html'] ?? ''),
            (string) ($config['css'] ?? ''),
            $missing,
        );

        if ($issues !== [] && isset($config['html'], $config['css'])) {
            try {
                $repaired = $this->repairWithImage($image, (string) $config['html'], (string) $config['css'], $issues, $requestedSlots, $role);
                $stillMissing = array_keys(array_filter(
                    $requestedSlots ?? self::DEFAULTS['slots'],
                    static fn (bool $on, string $key): bool => $on && ! ($repaired['slots'][$key] ?? false),
                    ARRAY_FILTER_USE_BOTH,
                ));
                $stillIssues = $this->structuralIssues($repaired['html'], $repaired['css'], $stillMissing);

                if (count($stillIssues) < count($issues)) {
                    $config = array_merge($config, $repaired);
                }
            } catch (Throwable) {
                // Keep the valid first pass when the optional repair fails.
            }
        }

        $logoDetected = isset($config['layers']) && is_array($config['layers']) && $config['layers'] !== [];

        return ['name' => $name, 'config' => $config, 'logo_detected' => $logoDetected];
    }

    /**
     * @param  list<string>  $missing
     * @return list<string>
     */
    private function structuralIssues(string $html, string $css, array $missing): array
    {
        $issues = [];

        if ($missing !== []) {
            $missingText = implode(', ', array_map(static fn (string $slot): string => '{{'.$slot.'}}', $missing));
            $issues[] = 'The first pass missed these required slots: '.$missingText;
        }

        if ($this->hasOpaqueRootBackground($css)) {
            $issues[] = 'The root .simedia-tpl-overlay must stay transparent without a solid background or outer border so the photo remains visible';
        }

        if (trim($html) !== '' && strlen($html) < 80) {
            $issues[] = 'The HTML structure is too minimal to reproduce the reference layout layers';
        }

        return $issues;
    }

    private function hasOpaqueRootBackground(string $css): bool
    {
        if (! preg_match_all('/\.simedia-tpl-overlay\s*\{([^}]*)\}/i', $css, $matches)) {
            return false;
        }

        foreach ($matches[1] as $body) {
            if (preg_match('/background(?:-color)?\s*:\s*(?!transparent\b|none\b)[^;]+/i', $body) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $issues
     * @return array{html: string, css: string, slots: array<string, bool>}
     */
    private function repairWithImage(UploadedFile $image, string $html, string $css, array $issues, ?array $requestedSlots = null, ?string $role = null): array
    {
        $mime = @mime_content_type($image->getRealPath()) ?: '';
        $text = $this->requestVision(
            prompt: $this->repairPrompt($html, $css, $issues, $requestedSlots, $role),
            mime: $mime,
            base64Image: base64_encode((string) file_get_contents($image->getRealPath())),
            temperature: 0.15,
            errorContext: 'repair request',
        );

        $decoded = $this->decodeJson($text, 'The vision provider returned invalid repair JSON.');

        return $this->htmlConfig($decoded, $requestedSlots);
    }

    /**
     * @param  list<string>  $issues
     */
    private function repairPrompt(string $html, string $css, array $issues, ?array $requestedSlots = null, ?string $role = null): string
    {
        $placeholders = $this->placeholderInstruction($requestedSlots);
        $issueList = implode('; ', $issues);
        $roleGuidance = $this->roleGuidance($role);

        return "Repair this social-media template using the reference image.\nIssues to fix: {$issueList}.\nKeep the photo area transparent (never paint .simedia-tpl-overlay or .tpl-root with a solid fill or outer border), anchor ornaments and overlapping badges relative to .card (position: relative), and include every enabled placeholder.\n{$placeholders}\n{$roleGuidance}\nReturn ONLY JSON {\"html\":\"...\",\"css\":\"...\"} with no markdown fences.\n\nHTML:\n".$html."\n\nCSS:\n".$css;
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    public function refine(string $html, string $css, string $instruction, ?array $requestedSlots = null, ?string $role = null): array
    {
        $this->assertVisionConfigured();

        $text = $this->requestVision(
            prompt: $this->refinePrompt($html, $css, $instruction, $requestedSlots, $role),
            mime: null,
            base64Image: null,
            temperature: 0.2,
            errorContext: 'request',
        );

        $decoded = $this->decodeJson($text, 'The vision provider returned invalid JSON.');

        return $this->htmlConfig($decoded, $requestedSlots);
    }

    private function assertVisionConfigured(): void
    {
        $apiKey = config('services.ninerouter.api_key');
        $baseUrl = config('services.ninerouter.base_url');
        $model = config('services.ninerouter.vision_model') ?: config('services.ninerouter.model');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === ''
            || ! is_string($model) || trim($model) === '') {
            throw new RuntimeException('The vision provider is not configured.');
        }
    }

    private function requestVision(
        string $prompt,
        ?string $mime,
        ?string $base64Image,
        float $temperature,
        string $errorContext,
    ): string {
        $apiKey = trim((string) config('services.ninerouter.api_key'));
        $baseUrl = rtrim(trim((string) config('services.ninerouter.base_url')), '/');
        $model = trim((string) (config('services.ninerouter.vision_model') ?: config('services.ninerouter.model')));
        $url = str_ends_with($baseUrl, '/chat/completions') ? $baseUrl : $baseUrl.'/chat/completions';

        $content = $base64Image !== null && $mime !== null
            ? [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$base64Image}"]],
            ]
            : $prompt;

        $payload = [
            'model' => $model,
            'temperature' => $temperature,
            'max_tokens' => 8192,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'user', 'content' => $content],
            ],
        ];

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->connectTimeout((int) config('services.ninerouter.connect_timeout', 15))
                ->timeout((int) config('services.ninerouter.timeout', 120))
                ->post($url, $payload);
        } catch (Throwable) {
            throw new RuntimeException('The vision provider could not be reached.');
        }

        if (! $response->successful()) {
            throw new RuntimeException("The vision provider rejected the {$errorContext} (HTTP ".$response->status().').');
        }

        $raw = data_get($response->json(), 'choices.0.message.content');

        if (is_array($raw)) {
            $raw = implode('', array_map(
                static fn (mixed $part): string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '',
                $raw,
            ));
        }

        return is_string($raw) ? trim($raw) : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $text, string $errorMessage): array
    {
        $text = trim($text);

        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
            $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        }

        $decoded = json_decode(trim($text), true);

        if (! is_array($decoded)) {
            throw new RuntimeException($errorMessage);
        }

        return $decoded;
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

        $logoLayer = $this->normalizeLogoLayer($answer['logo'] ?? null);

        if ($logoLayer !== null) {
            $normalized['layers'] = [$logoLayer];
        }

        if (is_string($answer['html'] ?? null) && is_string($answer['css'] ?? null)) {
            return array_merge($normalized, $this->htmlConfig($answer, $requestedSlots));
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeLogoLayer(mixed $raw): ?array
    {
        if (! is_array($raw) || ! ($raw['detected'] ?? false)) {
            return null;
        }

        $x = $this->clampFloat($raw['x'] ?? 6, -20, 95);
        $y = $this->clampFloat($raw['y'] ?? 5, -20, 180);
        $width = $this->clampFloat($raw['width'] ?? 18, 6, 45);
        $height = $this->clampFloat($raw['height'] ?? $width, 4, 45);
        $shape = is_string($raw['shape'] ?? null) ? strtolower(trim($raw['shape'])) : 'original';

        $borderRadius = match ($shape) {
            'circle' => 999,
            'rounded' => 24,
            default => 0,
        };

        $objectFit = is_string($raw['objectFit'] ?? null) && in_array($raw['objectFit'], ['contain', 'cover'], true)
            ? $raw['objectFit']
            : ($shape === 'circle' ? 'cover' : 'contain');

        $background = is_string($raw['background'] ?? null)
            && preg_match('/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/', trim($raw['background'])) === 1
            ? trim($raw['background'])
            : 'transparent';

        return [
            'id' => 'layer-logo-ai',
            'type' => 'logo',
            'name' => 'Brand logo',
            'visible' => true,
            'locked' => false,
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => $shape === 'circle' ? $width : $height,
            'rotation' => 0,
            'opacity' => 100,
            'src' => '',
            'objectFit' => $objectFit,
            'lockAspectRatio' => true,
            'naturalWidth' => null,
            'naturalHeight' => null,
            'background' => $background,
            'borderColor' => 'transparent',
            'borderWidth' => 0,
            'borderRadius' => $borderRadius,
            'paddingX' => 0,
            'paddingY' => 0,
        ];
    }

    private function clampFloat(mixed $value, float $min, float $max): float
    {
        if (! is_numeric($value)) {
            return $min;
        }

        return round(max($min, min($max, (float) $value)), 1);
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

    private function prompt(?array $requestedSlots = null, ?string $role = null): string
    {
        $placeholders = $this->placeholderInstruction($requestedSlots);
        $roleGuidance = $this->roleGuidance($role);

        return <<<PROMPT
Reconstruct this social-media template reference image as a clean, reusable HTML + CSS overlay.
Return ONLY valid JSON with no markdown fences: {"name":"short template name","html":"...","css":"...","logo":{"detected":false}}

Strict layout rules:
1. Transparent photo area: wrap all markup in <div class="tpl-root"> styled with width:100%; height:100%; display:flex; flex-direction:column; justify-content:flex-end; position:relative; background:transparent;. Never put a solid background or outer frame border on .simedia-tpl-overlay or .tpl-root; ignore any thin screenshot edge border on the reference image.
2. Layered bottom region: keep at least the top 50% completely transparent so the photo stays visible. When the reference has a dark lower panel with a lighter/colored inner card inside it, build two nested elements (<div class="panel" data-part="panel"><div class="card" data-part="card">...</div></div>) matching the exact hex fills and rounded corners.
3. Anchored ornaments & badges: set position:relative on .card, and position decorative quote marks (data-part="ornament") and overlapping category badges absolutely relative to .card — never floating in the middle of the photo.
4. Typography in cqw units: headline ~4.8cqw * var(--simedia-headline-scale, 1), opening ~2.6cqw * var(--simedia-body-scale, 1), category ~2.2cqw, handle ~1.9cqw, source ~1.8cqw. Match exact headline, body, badge, and badge-text contrast.
5. Safe elements only: div, span, p, h1-h3, header, footer, section, svg/path/rect/circle/polygon. Wrap each placeholder in its own element, add data-hide-if-empty on optional elements, never put pointer-events:none on text, and never use script, external images, @import, or url(http...).
6. Brand logo detection: inspect the reference image for any publisher/media brand logo, emblem, corner badge, or mascot logo (for example a circular, rounded-square, square, or transparent logo placed at a corner, in a header bar, or overlapping a card edge). If a brand logo is present, DO NOT hardcode or fake that brand's logo text or artwork inside the HTML/CSS — leave clean space for it and set "logo":{"detected":true,"x":<0-95 cqw from left>,"y":<0-120 cqw from top>,"width":<8-35 cqw>,"height":<6-35 cqw>,"shape":"original"|"rounded"|"circle","objectFit":"contain"|"cover","background":"transparent"|"#hex"}. If no brand logo exists in the reference, return "logo":{"detected":false}.
7. {$placeholders}
{$roleGuidance}
PROMPT;
    }

    private function refinePrompt(string $html, string $css, string $instruction, ?array $requestedSlots = null, ?string $role = null): string
    {
        $placeholders = $this->placeholderInstruction($requestedSlots);
        $roleGuidance = $this->roleGuidance($role);

        return 'Refine this social-media template while preserving safe HTML/CSS, transparent photo area, cqw/% units, scale variables, and data-hide-if-empty. '.$placeholders.' '.$roleGuidance.' Return ONLY JSON {"html":"...","css":"..."}. User instruction: '.trim($instruction)."\n\nHTML:\n".$html."\n\nCSS:\n".$css;
    }

    private function roleGuidance(?string $role): string
    {
        return match ($role) {
            'cover' => 'This is the COVER slide: lead with one hero headline, a category badge, and a compact handle/footer. Keep the first screen bold and uncluttered.',
            'content' => 'This is a CONTENT slide: make the point title and its explanation the focus, with a lighter header treatment than the cover.',
            'cta' => 'This is the CLOSING/CTA slide: make the conclusion and closing call-to-action the focus, with a clear action bar or pill.',
            default => '',
        };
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
