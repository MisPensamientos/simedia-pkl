<?php

namespace App\Services\Templates;

use App\Http\Requests\Api\V1\StoreTemplateRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
        $hasLayersOnly = isset($config['layers']) && is_array($config['layers']) && $config['layers'] !== [] && ! isset($config['html']);

        if ($hasLayersOnly && $missing !== []) {
            try {
                $repairedLayers = $this->repairLayersWithImage($image, $config['layers'], $missing, $requestedSlots, $role);
                $repairedSlots = $this->slotsFromLayers($repairedLayers, $requestedSlots);
                $stillMissing = array_keys(array_filter(
                    $requestedSlots ?? self::DEFAULTS['slots'],
                    static fn (bool $on, string $key): bool => $on && ! ($repairedSlots[$key] ?? false),
                    ARRAY_FILTER_USE_BOTH,
                ));

                if (count($stillMissing) < count($missing)) {
                    $config['layers'] = $repairedLayers;
                    $config['slots'] = $repairedSlots;
                }
            } catch (Throwable) {
                // Keep the valid first pass when the optional repair fails.
            }
        } elseif (! $hasLayersOnly) {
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
        }

        $logoDetected = isset($config['layers']) && is_array($config['layers'])
            && array_any($config['layers'], static fn (mixed $layer): bool => is_array($layer) && ($layer['type'] ?? null) === 'logo');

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
     * @param  list<array<string, mixed>>  $layers
     * @param  list<string>  $missing
     * @return list<array<string, mixed>>
     */
    private function repairLayersWithImage(UploadedFile $image, array $layers, array $missing, ?array $requestedSlots = null, ?string $role = null): array
    {
        $mime = @mime_content_type($image->getRealPath()) ?: '';
        $missingText = implode(', ', $missing);
        $placeholders = $this->placeholderInstruction($requestedSlots);
        $roleGuidance = $this->roleGuidance($role);
        $encodedLayers = json_encode($layers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';

        $prompt = "Repair this multi-layer social-media template so it matches the reference image at 95%+ fidelity.\nMissing required dynamic slot layers: {$missingText}.\nAdd the missing slot layers cleanly (use hideIfEmpty: true and subtle styling if not visibly shown in the reference) while preserving every existing shape, band, line, stripe, wave, and logo layer.\n{$placeholders}\n{$roleGuidance}\nReturn ONLY JSON {\"layers\":[...]} with no markdown fences.\n\nCurrent layers:\n{$encodedLayers}";

        $text = $this->requestVision(
            prompt: $prompt,
            mime: $mime,
            base64Image: base64_encode((string) file_get_contents($image->getRealPath())),
            temperature: 0.1,
            errorContext: 'repair request',
        );

        $decoded = $this->decodeJson($text, 'The vision provider returned invalid repair JSON.');
        $normalized = $this->normalizeLayers($decoded['layers'] ?? [], $requestedSlots);

        return $normalized !== [] ? $normalized : $layers;
    }

    /**
     * @param  list<array<string, mixed>>  $layers
     * @param  array<string, bool>|null  $requestedSlots
     * @return array{layers: list<array<string, mixed>>, slots: array<string, bool>}
     */
    public function refineLayers(array $layers, string $instruction, ?array $requestedSlots = null, ?string $role = null, ?UploadedFile $image = null): array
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

        $placeholders = $this->placeholderInstruction($requestedSlots);
        $roleGuidance = $this->roleGuidance($role);
        $encodedLayers = json_encode($layers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';
        $prompt = "Refine this multi-layer social-media template (canvas is 100cqw wide x 125cqw tall for 4:5). Keep every visual object as an individual layer in exact z-order, keep uploaded logo src values intact, keep the photo area uncovered (transparent), and apply the operator's instruction precisely.\n{$placeholders}\n{$roleGuidance}\nReturn ONLY JSON {\"layers\":[...]} with no markdown fences.\nUser instruction: ".trim($instruction)."\n\nCurrent layers:\n{$encodedLayers}";

        $text = $this->requestVision(
            prompt: $prompt,
            mime: $mime,
            base64Image: $base64Image,
            temperature: 0.15,
            errorContext: 'request',
        );

        $decoded = $this->decodeJson($text, 'The vision provider returned invalid JSON.');
        $nextLayers = $this->normalizeLayers($decoded['layers'] ?? [], $requestedSlots, preserveSrc: true);

        if ($nextLayers === []) {
            throw new RuntimeException('The vision provider returned no layers.');
        }

        return [
            'layers' => $nextLayers,
            'slots' => $this->slotsFromLayers($nextLayers, $requestedSlots),
        ];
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
        $baseUrl = trim((string) config('services.ninerouter.base_url'));
        $visionModel = trim((string) (config('services.ninerouter.vision_model') ?? ''));
        $defaultModel = trim((string) (config('services.ninerouter.model') ?? ''));
        $primaryModel = $visionModel !== '' ? $visionModel : $defaultModel;
        $models = $visionModel !== '' && $defaultModel !== '' && $visionModel !== $defaultModel
            ? [$visionModel, $defaultModel]
            : [$primaryModel];
        $url = $this->chatCompletionsUrl($baseUrl);

        $content = $base64Image !== null && $mime !== null
            ? [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$base64Image}"]],
            ]
            : $prompt;

        $lastResponse = null;

        foreach ($models as $index => $model) {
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

            if ($response->successful()) {
                $raw = data_get($response->json(), 'choices.0.message.content');

                if (is_array($raw)) {
                    $raw = implode('', array_map(
                        static fn (mixed $part): string => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '',
                        $raw,
                    ));
                }

                return is_string($raw) ? trim($raw) : '';
            }

            $lastResponse = $response;

            Log::warning('9router Vision rejected request', [
                'model' => $model,
                'endpoint' => $this->safeEndpointForLog($url),
                'status' => $response->status(),
                'reason' => $this->extractErrorMessage($response),
            ]);

            if ($response->status() === 404 && $index < count($models) - 1) {
                continue;
            }

            break;
        }

        $status = $lastResponse instanceof Response ? $lastResponse->status() : 503;

        throw new RuntimeException("The vision provider rejected the {$errorContext} (HTTP {$status}).");
    }

    private function chatCompletionsUrl(string $baseUrl): string
    {
        $trimmed = rtrim(trim($baseUrl), '/');

        if (str_ends_with($trimmed, '/chat/completions')) {
            return $trimmed;
        }

        $path = trim((string) parse_url($trimmed, PHP_URL_PATH), '/');

        if ($path === '') {
            return $trimmed.'/v1/chat/completions';
        }

        return $trimmed.'/chat/completions';
    }

    private function safeEndpointForLog(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return '';
        }

        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';

        return $scheme.$host.$port.$path;
    }

    private function extractErrorMessage(Response $response): string
    {
        $message = data_get($response->json(), 'error.message');

        return is_string($message) && trim($message) !== ''
            ? mb_substr(trim($message), 0, 300)
            : mb_substr(trim($response->body()), 0, 300);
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

        $layers = $this->normalizeLayers($answer['layers'] ?? null, $requestedSlots);
        $logoLayer = $this->normalizeLogoLayer($answer['logo'] ?? null);

        if ($logoLayer !== null && ! array_any($layers, static fn (array $item): bool => $item['type'] === 'logo')) {
            $layers[] = $logoLayer;
        }

        if ($layers !== []) {
            $normalized['layers'] = $layers;
        }

        $hasHtml = is_string($answer['html'] ?? null) && trim($answer['html']) !== '';
        $hasCss = is_string($answer['css'] ?? null) && trim($answer['css']) !== '';

        if ($layers !== [] && ! $hasHtml) {
            $normalized['slots'] = $this->slotsFromLayers($layers, $requestedSlots);

            return $normalized;
        }

        if ($hasHtml && $hasCss) {
            return array_merge($normalized, $this->htmlConfig($answer, $requestedSlots));
        }

        return $normalized;
    }

    /**
     * @param  array<string, bool>|null  $requestedSlots
     * @return list<array<string, mixed>>
     */
    private function normalizeLayers(mixed $rawLayers, ?array $requestedSlots = null, bool $preserveSrc = false): array
    {
        if (! is_array($rawLayers)) {
            return [];
        }

        $normalized = [];
        $usedIds = [];

        foreach (array_slice($rawLayers, 0, 40) as $index => $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $type = is_string($raw['type'] ?? null) ? strtolower(trim($raw['type'])) : '';

            if (! in_array($type, ['slot', 'logo', 'text', 'shape', 'scrim'], true)) {
                continue;
            }

            $rawId = is_string($raw['id'] ?? null) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $raw['id']) : '';
            $baseId = is_string($rawId) && $rawId !== '' ? substr($rawId, 0, 34) : "layer-{$type}-".($index + 1);
            $id = $baseId;
            $suffix = 2;

            while (isset($usedIds[$id])) {
                $id = substr($baseId, 0, 34).'-'.$suffix++;
            }

            $usedIds[$id] = true;
            $name = is_string($raw['name'] ?? null) && trim($raw['name']) !== ''
                ? mb_substr(trim($raw['name']), 0, 60)
                : ucfirst($type).' '.($index + 1);

            $base = [
                'id' => $id,
                'type' => $type,
                'name' => $name,
                'visible' => array_key_exists('visible', $raw) ? (bool) $raw['visible'] : true,
                'locked' => array_key_exists('locked', $raw) ? (bool) $raw['locked'] : ($type === 'scrim'),
                'x' => $this->clampFloat($raw['x'] ?? 0, -50, 150),
                'y' => $this->clampFloat($raw['y'] ?? 0, -50, 220),
                'width' => $this->clampFloat($raw['width'] ?? ($type === 'scrim' ? 100 : 30), 0.3, 120),
                'height' => array_key_exists('height', $raw) && $raw['height'] !== null
                    ? $this->clampFloat($raw['height'], 0.3, 220)
                    : null,
                'rotation' => $this->clampFloat($raw['rotation'] ?? 0, -180, 180),
                'opacity' => $this->clampFloat($raw['opacity'] ?? ($type === 'scrim' ? 90 : 100), 0, 100),
            ];

            if ($type === 'scrim') {
                $dir = is_string($raw['scrimDirection'] ?? null) && in_array($raw['scrimDirection'], ['bottom', 'top', 'full'], true)
                    ? $raw['scrimDirection']
                    : 'bottom';

                $normalized[] = array_merge($base, [
                    'x' => 0.0,
                    'y' => 0.0,
                    'width' => 100.0,
                    'height' => null,
                    'scrimDirection' => $dir,
                    'scrimColor' => $this->normalizeHexOrTransparent($raw['scrimColor'] ?? null, '#000000'),
                    'scrimCoverage' => $this->clampFloat($raw['scrimCoverage'] ?? 75, 20, 100),
                ]);

                continue;
            }

            if ($type === 'shape') {
                $kind = is_string($raw['shapeKind'] ?? null) && in_array(strtolower($raw['shapeKind']), ['rectangle', 'circle', 'line', 'stripes', 'wave'], true)
                    ? strtolower($raw['shapeKind'])
                    : 'rectangle';

                $height = $base['height'] ?? match ($kind) {
                    'line' => 0.5,
                    'wave' => 8.0,
                    'circle' => $base['width'],
                    default => 20.0,
                };

                $normalized[] = array_merge($base, [
                    'height' => $height,
                    'shapeKind' => $kind,
                    'background' => $this->normalizeHexOrTransparent($raw['background'] ?? null, '#FFFFFF'),
                    'borderColor' => $this->normalizeHexOrTransparent($raw['borderColor'] ?? null, 'transparent'),
                    'borderWidth' => $this->clampFloat($raw['borderWidth'] ?? 0, 0, 24),
                    'borderRadius' => $kind === 'circle' ? 999 : $this->clampFloat($raw['borderRadius'] ?? 0, 0, 999),
                ]);

                continue;
            }

            if ($type === 'logo') {
                $shape = is_string($raw['shape'] ?? null) ? strtolower(trim($raw['shape'])) : null;
                $borderRadius = $shape === 'circle'
                    ? 999
                    : ($shape === 'rounded' ? 24 : $this->clampFloat($raw['borderRadius'] ?? 0, 0, 999));
                $objectFit = is_string($raw['objectFit'] ?? null) && in_array($raw['objectFit'], ['contain', 'cover'], true)
                    ? $raw['objectFit']
                    : ($borderRadius >= 900 ? 'cover' : 'contain');
                $src = $preserveSrc && is_string($raw['src'] ?? null) && str_starts_with($raw['src'], '/storage/media/templates/')
                    ? $raw['src']
                    : '';

                $normalized[] = array_merge($base, [
                    'height' => $borderRadius >= 900 ? $base['width'] : ($base['height'] ?? $base['width']),
                    'src' => $src,
                    'objectFit' => $objectFit,
                    'lockAspectRatio' => array_key_exists('lockAspectRatio', $raw) ? (bool) $raw['lockAspectRatio'] : true,
                    'naturalWidth' => is_int($raw['naturalWidth'] ?? null) ? $raw['naturalWidth'] : null,
                    'naturalHeight' => is_int($raw['naturalHeight'] ?? null) ? $raw['naturalHeight'] : null,
                    'background' => $this->normalizeHexOrTransparent($raw['background'] ?? null, 'transparent'),
                    'borderColor' => $this->normalizeHexOrTransparent($raw['borderColor'] ?? null, 'transparent'),
                    'borderWidth' => $this->clampFloat($raw['borderWidth'] ?? 0, 0, 24),
                    'borderRadius' => $borderRadius,
                    'paddingX' => $this->clampFloat($raw['paddingX'] ?? 0, 0, 20),
                    'paddingY' => $this->clampFloat($raw['paddingY'] ?? 0, 0, 20),
                ]);

                continue;
            }

            // slot or text
            $fontWeightRaw = is_numeric($raw['fontWeight'] ?? null) ? (int) $raw['fontWeight'] : 700;
            $fontWeight = match (true) {
                $fontWeightRaw >= 750 => 800,
                $fontWeightRaw >= 650 => 700,
                $fontWeightRaw >= 550 => 600,
                $fontWeightRaw >= 450 => 500,
                default => 400,
            };
            $textAlign = is_string($raw['textAlign'] ?? null) && in_array($raw['textAlign'], ['left', 'center', 'right', 'justify'], true)
                ? $raw['textAlign']
                : 'left';

            $fontFamily = is_string($raw['fontFamily'] ?? null)
                && in_array(strtolower(trim($raw['fontFamily'])), StoreTemplateRequest::FONT_FAMILIES, true)
                ? strtolower(trim($raw['fontFamily']))
                : null;

            $typography = [
                'height' => null,
                'fontFamily' => $fontFamily,
                'fontSize' => $this->clampFloat($raw['fontSize'] ?? 32, 1, 500),
                'fontWeight' => $fontWeight,
                'textAlign' => $textAlign,
                'lineHeight' => $this->clampFloat($raw['lineHeight'] ?? 1.2, 0.8, 2.4),
                'letterSpacing' => $this->clampFloat($raw['letterSpacing'] ?? 0, -0.1, 0.4),
                'uppercase' => (bool) ($raw['uppercase'] ?? false),
                'color' => $this->normalizeHexOrTransparent($raw['color'] ?? null, '#FFFFFF'),
                'background' => $this->normalizeHexOrTransparent($raw['background'] ?? null, 'transparent'),
                'borderColor' => $this->normalizeHexOrTransparent($raw['borderColor'] ?? null, 'transparent'),
                'borderWidth' => $this->clampFloat($raw['borderWidth'] ?? 0, 0, 24),
                'borderRadius' => $this->clampFloat($raw['borderRadius'] ?? 0, 0, 999),
                'paddingX' => $this->clampFloat($raw['paddingX'] ?? 0, 0, 20),
                'paddingY' => $this->clampFloat($raw['paddingY'] ?? 0, 0, 20),
            ];

            if ($type === 'slot') {
                $slotKey = is_string($raw['slotKey'] ?? null) ? strtolower(trim($raw['slotKey'])) : '';

                if (! in_array($slotKey, ['category', 'headline', 'opening', 'handle', 'source'], true)) {
                    continue;
                }

                if ($requestedSlots !== null && ($requestedSlots[$slotKey] ?? true) === false) {
                    continue;
                }

                $normalized[] = array_merge($base, $typography, [
                    'slotKey' => $slotKey,
                    'hideIfEmpty' => array_key_exists('hideIfEmpty', $raw) ? (bool) $raw['hideIfEmpty'] : ($slotKey !== 'headline'),
                ]);

                continue;
            }

            $text = is_string($raw['text'] ?? null) ? mb_substr(trim($raw['text']), 0, 500) : '';
            if ($text === '') {
                continue;
            }

            $normalized[] = array_merge($base, $typography, [
                'text' => $text,
            ]);
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $layers
     * @param  array<string, bool>|null  $requestedSlots
     * @return array{category: bool, headline: bool, opening: bool, handle: bool, source: bool}
     */
    private function slotsFromLayers(array $layers, ?array $requestedSlots = null): array
    {
        $found = ['category' => false, 'headline' => false, 'opening' => false, 'handle' => false, 'source' => false];

        foreach ($layers as $layer) {
            if (($layer['type'] ?? null) === 'slot' && ($layer['visible'] ?? true) === true) {
                $key = $layer['slotKey'] ?? null;
                if (is_string($key) && array_key_exists($key, $found)) {
                    $found[$key] = ($requestedSlots[$key] ?? true);
                }
            }
        }

        return $found;
    }

    private function normalizeHexOrTransparent(mixed $value, string $fallback): string
    {
        if (is_string($value) && preg_match('/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/', trim($value)) === 1) {
            return trim($value);
        }

        return $fallback;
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
Your job is to decompose the uploaded reference image into a COMPLETE, EDITABLE MULTI-LAYER template where EVERY SINGLE VISUAL OBJECT is its own separate layer in the "layers" array — matching the reference at 95%+ visual fidelity while leaving the photo window uncovered (transparent) so any photo sits cleanly behind the layers.

Do NOT emit monolithic HTML/CSS (`tpl-root` or `data-part=` blobs). Decompose EVERY visual object into individual objects in `"layers"` in bottom-to-top z-order!

Canvas coordinate system (4:5 portrait reference):
- Width = 100 cqw (x from 0 to 100), Height = 125 cqw (y from 0 to 125).
- 1 cqw = 10.8px on a 1080×1350px export.
- fontSize is in pt on a 1080px canvas: bold headlines are typically 28–56 pt, body/opening paragraphs 18–26 pt, handles/sources/badges 14–22 pt.
- borderRadius is in px at 1080px (0 = sharp, 16–36 = rounded card, 999 = full pill/circle).

Return ONLY valid JSON with no markdown fences:
{
  "name": "short template name",
  "analysis": {
    "archetype": "split-3-band | top-card-bottom-photo | bottom-panel | curved-wave-bottom | floating-card | framed-cutout | notebook-frame",
    "photoWindow": { "topCqw": 0, "bottomCqw": 75, "leftCqw": 0, "rightCqw": 100 },
    "palette": ["#HEX1", "#HEX2", "#HEX3"]
  },
  "layers": [
    ...every visual object from back (lowest z-index) to front (highest z-index)...
  ]
}

ALLOWED LAYER OBJECT SCHEMAS:
1. Gradient overlay ("type": "scrim") — ONLY if the reference darkens/tints the photo:
   {"id":"scrim-1","type":"scrim","name":"Bottom gradient","visible":true,"locked":true,"x":0,"y":0,"width":100,"height":null,"opacity":85,"scrimDirection":"bottom|top|full","scrimColor":"#000000","scrimCoverage":70}

2. Shape / Panel / Band / Card / Frame Rail / Hairline / Accent Square / Stripes / Curved Wave ("type": "shape"):
   {"id":"panel-top","type":"shape","name":"Top white header","visible":true,"locked":false,"x":0,"y":0,"width":100,"height":37,"rotation":0,"opacity":100,"shapeKind":"rectangle|circle|line|stripes|wave","background":"#FFFFFF","borderColor":"transparent","borderWidth":0,"borderRadius":0}
   - "rectangle": solid bands, colored headline blocks, floating cards, frame rails (top/bottom/left/right), bottom footer strips, corner accent squares.
   - "circle": circular badges or dots.
   - "line": thin horizontal (`height: 0.4`) or vertical (`width: 0.4`) hairline rules.
   - "stripes": diagonal hatched stripe bars (e.g. vertical orange-and-white diagonal stripe bar along a panel edge).
   - "wave": smooth curved wave transition sitting flush on top of a colored bottom panel (`height: 7–10`, exact same `background` hex as the bottom panel directly below it).

3. Brand Logo ("type": "logo") — REQUIRED whenever ANY publisher/media logo, emblem, mascot, or corner badge appears in the reference:
   {"id":"logo-1","type":"logo","name":"Brand logo","visible":true,"locked":false,"x":77.5,"y":13,"width":20,"height":20,"rotation":0,"opacity":100,"src":"","objectFit":"cover|contain","shape":"circle|rounded|original","background":"transparent","borderRadius":999}
   - ALWAYS leave `"src": ""` (the operator will upload their own brand logo into this exact slot!).
   - NEVER recreate the reference's brand logo or brand name as a "text" layer!
   - Use `"shape": "circle"` + `"borderRadius": 999` + `"objectFit": "cover"` for circular logos; `"shape": "rounded"` + `"borderRadius": 24` for rounded-square logos; `"shape": "original"` + `"objectFit": "contain"` for transparent/freeform logos.

4. Dynamic Content Slot ("type": "slot") — bound to live post copy (`slotKey`: "category" | "headline" | "opening" | "handle" | "source"):
   {"id":"slot-headline","type":"slot","name":"Headline","visible":true,"locked":false,"x":4,"y":13,"width":68,"height":null,"rotation":0,"opacity":100,"slotKey":"headline","hideIfEmpty":false,"fontSize":34,"fontWeight":800,"textAlign":"left|center|right|justify","lineHeight":1.15,"letterSpacing":0,"uppercase":true,"color":"#FFFFFF","background":"transparent","borderColor":"transparent","borderWidth":0,"borderRadius":0,"paddingX":0,"paddingY":0}

5. Static Text ("type": "text") — ONLY for fixed non-brand UI labels (e.g. "GESER →", "BREAKING", "Simpan & Bagikan"):
   {"id":"text-1","type":"text","name":"Swipe label","visible":true,"locked":false,"x":70,"y":115,"width":24,"height":null,"rotation":0,"opacity":100,"text":"GESER →","fontSize":18,"fontWeight":700,"textAlign":"center","lineHeight":1.1,"letterSpacing":0.04,"uppercase":false,"color":"#FFFFFF","background":"#10B981","borderRadius":999,"paddingX":2,"paddingY":1}

EXACT MULTI-LAYER RECIPES FOR REAL NEWSROOM ARCHETYPES:
- "split-3-band" (e.g. top white header + horizontal black hairline + orange accent square + left orange headline panel + right white logo area, middle transparent photo window y:37..87, bottom white body panel + left diagonal orange "stripes" bar + right vertical black "line" + right orange accent square + bottom orange footer strip):
  Emit EACH of those ~10–12 objects as its own layer! Leave the middle photo band (y:37..87) completely empty so the photo shines through!
- "framed-cutout" (e.g. teal/paper 4-sided frame around a middle photo cutout):
  NEVER put one giant opaque rectangle covering the center! Emit 4 separate frame rail layers (Top header band, Bottom footer band, Left rail, Right rail) leaving the center photo window 100% open!
- "curved-wave-bottom" (e.g. upper photo + circular logo top-left + curved cyan wave + solid cyan bottom panel + centered headline + handle):
  Emit: 1) Bottom solid panel rectangle (`y:80, height:45`), 2) Curved `"wave"` shape (`y:72, height:9`, overlapping 1cqw so there is zero gap), 3) Circular `"logo"` top-left, 4) `"headline"` slot, 5) `"handle"` slot!
- "top-card-bottom-photo" (e.g. rounded white top card + rounded-square logo left + soft-gray rounded headline box right + photo below):
  Emit: 1) White rounded top card rectangle (`y:0..34`), 2) Soft-gray rounded headline card rectangle (`x:25, y:10, width:71, height:20, borderRadius:22`), 3) Rounded `"logo"` (`x:3, y:10, width:19, height:19, shape:"rounded"`), 4) `"headline"` slot inside the gray box!
- "bottom-panel" / "floating-card":
  Emit exact background panel/card rectangle, any colored accent line/bar underneath, thin outer edge border strips if present, logo layer, and text slots!

CRITICAL RULES:
- Sample the EXACT hex colors from the reference (vivid oranges, cyans, teals, creams, blacks, whites).
- Every separate visual element MUST be its own layer with a clear descriptive name (e.g., "Top white header", "Orange headline box", "Top hairline", "Top accent square", "Left diagonal stripes", "Bottom white panel", "Bottom orange bar", "Brand logo", "Headline", "Opening text").
- {$placeholders}
- Place every slot visibly present in the reference at its exact position and style. For any enabled slot NOT visibly shown in the reference, either include it discreetly (`fontSize: 14`, `opacity: 80`, `hideIfEmpty: true`, transparent background) or place it cleanly in an unobtrusive margin — NEVER invent loud boxes or pills not present in the reference!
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
