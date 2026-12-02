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
            temperature: 0.1,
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
                    $preservedLayers = $repaired['layers'] ?? $config['layers'] ?? null;
                    $config = array_merge($config, $repaired);

                    if (is_array($preservedLayers) && $preservedLayers !== []) {
                        $config['layers'] = $preservedLayers;
                    }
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
     * @return array{html: string, css: string, slots: array<string, bool>, layers?: list<array<string, mixed>>}
     */
    private function repairWithImage(UploadedFile $image, string $html, string $css, array $issues, ?array $requestedSlots = null, ?string $role = null): array
    {
        $mime = @mime_content_type($image->getRealPath()) ?: '';
        $text = $this->requestVision(
            prompt: $this->repairPrompt($html, $css, $issues, $requestedSlots, $role),
            mime: $mime,
            base64Image: base64_encode((string) file_get_contents($image->getRealPath())),
            temperature: 0.1,
            errorContext: 'repair request',
        );

        $decoded = $this->decodeJson($text, 'The vision provider returned invalid repair JSON.');
        $repaired = $this->htmlConfig($decoded, $requestedSlots);
        $logoLayer = $this->normalizeLogoLayer($decoded['logo'] ?? null);

        if ($logoLayer !== null) {
            $repaired['layers'] = [$logoLayer];
        }

        return $repaired;
    }

    /**
     * @param  list<string>  $issues
     */
    private function repairPrompt(string $html, string $css, array $issues, ?array $requestedSlots = null, ?string $role = null): string
    {
        $placeholders = $this->placeholderInstruction($requestedSlots);
        $issueList = implode('; ', $issues);
        $roleGuidance = $this->roleGuidance($role);

        return "Repair and visually refine this social-media template so it matches the reference image at 95%+ fidelity.\nIssues to fix: {$issueList}.\nRules:\n- Keep .simedia-tpl-overlay and .tpl-root transparent (background: transparent) and leave the reference's exact photo window region 100% transparent so the user's photo shows through.\n- Match the reference's exact macro layout (top-header + middle-photo + bottom-body, top-card + bottom-photo, 4-sided framed cutout, curved SVG wave bottom panel, or floating card), exact hex colors, exact typography alignment/weight/case, and every decorative motif (hatched diagonal stripes, hairline rules, accent squares, SVG curves, rounded frames).\n- Never hardcode the reference's brand logo or brand name; preserve or refine the \"logo\" object if a brand logo exists.\n- {$placeholders}\n{$roleGuidance}\nReturn ONLY JSON {\"html\":\"...\",\"css\":\"...\",\"logo\":{\"detected\":false}} with no markdown fences.\n\nHTML:\n".$html."\n\nCSS:\n".$css;
    }

    /**
     * @param  array<string, bool>|null  $requestedSlots
     * @return array<string, mixed>
     */
    public function refine(string $html, string $css, string $instruction, ?array $requestedSlots = null, ?string $role = null, ?UploadedFile $image = null): array
    {
        $this->assertVisionConfigured();

        $mime = null;
        $base64Image = null;

        if ($image !== null) {
            $detectedMime = @mime_content_type($image->getRealPath()) ?: '';
            if (in_array($detectedMime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                $mime = $detectedMime;
                $base64Image = base64_encode((string) file_get_contents($image->getRealPath()));
            }
        }

        $text = $this->requestVision(
            prompt: $this->refinePrompt($html, $css, $instruction, $requestedSlots, $role),
            mime: $mime,
            base64Image: $base64Image,
            temperature: 0.15,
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
You are a pixel-precision social-media newsroom template engineer.
Your goal is to reconstruct the uploaded reference image as a reusable HTML + CSS overlay that matches the reference at 95%+ visual fidelity while keeping the photo area transparent so any operator photo can sit behind it.

Return ONLY valid JSON with no markdown fences:
{
  "name": "short template name",
  "analysis": {
    "archetype": "split-3-band | top-card-bottom-photo | bottom-panel | curved-wave-bottom | floating-card | framed-cutout | notebook-frame",
    "photoWindow": { "topPct": 0, "bottomPct": 60, "leftPct": 0, "rightPct": 100 },
    "palette": ["#HEX1", "#HEX2", "#HEX3"],
    "decorations": ["list every geometric stripe, hairline, accent square, curve, border, or shadow seen"]
  },
  "html": "...",
  "css": "...",
  "logo": {
    "detected": false
  }
}

STEP 1 — MEASURE THE REFERENCE BEFORE CODING (put exact observations in "analysis"):
- Identify the EXACT macro layout archetype. NEVER force a bottom-only card if the reference puts the headline at the top, splits into 3 bands, uses a 4-sided frame, or uses a curved wave!
- Measure exact band proportions (% of canvas height/width) and exact photo window position:
  A) "split-3-band" (e.g. colored top headline block + top-right white logo cell, middle full-width transparent photo, bottom white body panel with accent bars/stripes):
     Use `.tpl-root { position:absolute; inset:0; width:100%; height:100%; display:grid; grid-template-rows: <top%> <photo%> <bottom%>; background:transparent; }`.
     Keep the middle photo row `background: transparent` with ZERO fill!
     Build the top band and bottom band with exact sub-grids/flex columns, exact hex colors, thin accent hairlines, overlapping corner accent squares, diagonal hatched stripe bars (`repeating-linear-gradient(-45deg, #COLOR 0 1.2cqw, transparent 1.2cqw 2.4cqw)`), and full-width bottom accent strips.
  B) "framed-cutout" (e.g. solid/textured colored outer frame on all 4 sides around a rectangular or rounded inner photo window, with header above and headline/handle below):
     NEVER paint a solid background over the photo cutout! Build it as a 3-row CSS Grid where the middle row is a 3-column grid (`<left-rail> 1fr <right-rail>`): left rail, right rail, top header, and bottom footer carry the solid frame color, while the center photo window cell is `background: transparent`! For a rounded white card with a photo cutout inside a colored outer frame, use top/bottom/left/right opaque panels around the transparent photo window.
  C) "top-card-bottom-photo" (e.g. rounded white notification/header sheet at top with logo left + rounded headline box right, transparent photo filling lower ~70%):
     Use `.tpl-root` flex-column `justify-content: flex-start`, solid top sheet with exact rounded corners/shadow/close badge, and transparent photo area below (`flex: 1; background: transparent`).
  D) "curved-wave-bottom" (e.g. transparent upper photo + smooth curved/wavy divider flowing seamlessly into a solid colored bottom panel):
     Use `.tpl-root` flex-column `justify-content: flex-end`. Put a transparent spacer (`flex: 1; background: transparent`), then an inline `<svg class="tpl-wave" viewBox="0 0 1000 90" preserveAspectRatio="none"><path d="M0,20 Q500,90 1000,20 L1000,90 L0,90 Z" fill="#EXACT_HEX"/></svg>` styled `display:block; width:100%; height:7cqw; margin-bottom:-1px;` sitting flush directly above the solid bottom panel with the exact same `#EXACT_HEX` fill.
  E) "bottom-panel" or "floating-card" (e.g. upper photo + clean solid white bottom panel with accent underline, OR full photo + floating cream/colored card near bottom + optional thin outer frame border):
     Keep the photo area transparent; match exact card fill, border-radius, drop shadow, thin edge borders, and accent lines.
  F) "notebook-frame" (e.g. white page card with spiral rings along the left edge via inline SVG, inner transparent photo window, bottom headline inside the page):
     Build the page frame with opaque borders/header/footer surrounding a transparent inner photo window, and draw clean repeating spiral rings in an inline `<svg>`.

STEP 2 — PIXEL-FAITHFUL CSS & TYPOGRAPHY RULES:
1. Root contract: wrap everything in `<div class="tpl-root">` with `position:absolute; inset:0; width:100%; height:100%; box-sizing:border-box; overflow:hidden; background:transparent;`. NEVER put a solid fill on `.simedia-tpl-overlay` or `.tpl-root`.
2. Editable hooks: add `data-part="panel"` on major colored bands/headers/footers, `data-part="card"` on headline/body cards, and `data-part="ornament"` on decorative accent squares/bars/stripes so operators can fine-tune them in the editor.
3. Exact colors: sample the true dominant hex colors from the reference (vivid oranges, teals, cyans, warm creams, crisp whites, deep blacks/charcoals). Do NOT mute or replace them with default green/blue.
4. Exact typography in `cqw` (canvas is 1080px wide, so `1cqw = 10.8px`):
   - Headline: match exact placement (top or bottom!), alignment (left/center), weight (`700`/`800`/`900`), uppercase vs sentence case, color, line-height (`1.08–1.22`), and size (`~4.2cqw–5.8cqw * var(--simedia-headline-scale, 1)`).
   - Opening/body paragraph: match exact placement (e.g. bottom white band in 3-band splits!), weight (`500`/`600`), color, line-height (`1.38–1.5`), and size (`~2.4cqw–3.0cqw * var(--simedia-body-scale, 1)`).
   - Handle / Source / Category: match exact visible position, casing, and color.
   - NEVER use `px` or `rem` for layout/font sizes; use `cqw` and `%` so 4:5, 1:1, and 9:16 scale cleanly.
5. Safe elements only: `div, span, p, h1-h3, header, footer, section, article, main, svg, g, path, rect, circle, polygon, line, polyline, ellipse, defs, linearGradient, stop`. Wrap each placeholder in its own element, add `data-hide-if-empty="true"` on optional slots, never put `pointer-events:none` on text slots, and never use `script`, `img`, `@import`, or `url(http...)`.

STEP 3 — BRAND LOGO DETECTION (CRITICAL):
- Inspect the entire reference image for ANY publisher/media logo, emblem, mascot, corner badge, or brand mark (circular, rounded-square, square, or transparent cutout — at a corner, inside a white header cell, or overlapping a panel edge).
- If a brand logo exists:
  1. DO NOT draw, write, or fake that reference's brand logo, mascot, or brand title inside the HTML/CSS! Leave its exact slot/cell clean and empty (e.g. keep the top-right white cell empty in a 3-band split).
  2. Report its EXACT bounding box on a `100cqw` wide × `125cqw` tall (4:5) canvas:
     `"logo": {"detected": true, "x": <0..95>, "y": <0..120>, "width": <8..35>, "height": <6..35>, "shape": "original"|"rounded"|"circle", "objectFit": "contain"|"cover", "background": "transparent"|"#hex"}`
     - Use `"shape": "circle"` and `"objectFit": "cover"` when the reference shows a circular logo badge.
     - Use `"shape": "rounded"` when the reference shows a rounded-square app-icon logo.
     - Use `"shape": "original"` and `"objectFit": "contain"` for transparent/freeform or rectangular logos.
- If NO brand logo exists, return `"logo": {"detected": false}`.

STEP 4 — SLOT DISCIPLINE:
- {$placeholders}
- Place every slot that is VISIBLY present in the reference in its exact reference position and style.
- If an enabled placeholder is NOT visibly present in the reference image, still include it in the HTML with `data-hide-if-empty="true"` in a discreet, low-footprint corner/margin (small `1.6cqw` text, transparent background) — NEVER invent loud colored pills, extra footer bars, or boxes that are not in the reference image!
{$roleGuidance}
PROMPT;
    }

    private function refinePrompt(string $html, string $css, string $instruction, ?array $requestedSlots = null, ?string $role = null): string
    {
        $placeholders = $this->placeholderInstruction($requestedSlots);
        $roleGuidance = $this->roleGuidance($role);

        return 'Refine this social-media template while preserving safe HTML/CSS, transparent photo window, exact visual decorations (stripes, hairlines, accent squares, SVG waves, frames), cqw/% units, scale variables, empty logo space, and data-hide-if-empty. '.$placeholders.' '.$roleGuidance.' Return ONLY JSON {"html":"...","css":"..."}. User instruction: '.trim($instruction)."\n\nHTML:\n".$html."\n\nCSS:\n".$css;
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
