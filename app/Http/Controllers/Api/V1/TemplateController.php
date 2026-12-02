<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTemplateRequest;
use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\InstagramAccount;
use App\Models\Template;
use App\Services\Cache\SimediaCache;
use App\Services\Logging\JobLogRecorder;
use App\Services\Templates\DefaultTemplateSeeder;
use App\Services\Templates\TemplateDesignAnalyzer;
use App\Services\Templates\TemplateHtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TemplateController extends Controller
{
    public function __construct(private readonly SimediaCache $cache) {}

    private const DEFAULT_CONFIG = [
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

    public function store(StoreTemplateRequest $request): JsonResponse
    {
        $data = $request->validated();
        $template = new Template;
        $template->forceFill([
            'user_id' => $request->user()->id,
            'slug' => 'custom-'.strtolower((string) Str::ulid()),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'content_type' => $data['content_type'] ?? 'Carousel',
            'config' => $this->mergeConfig($data['config'] ?? []),
        ])->save();

        $this->cache->forgetTemplates($request->user()->id);

        return TemplateResource::make($template)->response()->setStatusCode(201);
    }

    public function restoreDefaults(Request $request, DefaultTemplateSeeder $seeder): JsonResponse
    {
        $restored = $seeder->restoreMissingFor($request->user());

        if ($restored > 0) {
            $this->cache->forgetTemplates($request->user()->id);
        }

        return response()->json(['data' => ['restored' => $restored]]);
    }

    public function update(StoreTemplateRequest $request, Template $template): JsonResponse
    {
        $data = $request->validated();
        $template->forceFill([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'content_type' => $data['content_type'] ?? $template->content_type,
            'config' => $this->mergeConfig($data['config'] ?? []),
        ])->save();

        $this->cache->forgetTemplates($template->user_id);

        return TemplateResource::make($template->refresh())->response();
    }

    public function destroy(Template $template): JsonResponse
    {
        $connectedAccounts = InstagramAccount::query()
            ->where('user_id', $template->user_id)
            ->where('template_id', $template->slug)
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->whereNull('superseded_at')
            ->get(['id', 'username']);

        if ($connectedAccounts->isNotEmpty()) {
            $handles = $connectedAccounts
                ->pluck('username')
                ->filter(fn (mixed $name): bool => is_string($name) && trim($name) !== '')
                ->map(fn (string $name): string => '@'.ltrim(trim($name), '@'))
                ->values()
                ->all();

            $who = $handles !== [] ? implode(', ', $handles) : 'a connected Instagram account';

            throw ValidationException::withMessages([
                'template' => "This template is still used by {$who}. Switch the account template in Accounts first.",
            ]);
        }

        InstagramAccount::query()
            ->where('user_id', $template->user_id)
            ->where('template_id', $template->slug)
            ->update(['template_id' => null]);

        $userId = $template->user_id;
        $template->delete();
        $this->cache->forgetTemplates($userId);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function analyze(Request $request, TemplateDesignAnalyzer $analyzer, JobLogRecorder $recorder): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
            'slots' => ['sometimes', 'nullable'],
            'role' => ['sometimes', 'nullable', 'string', Rule::in(['cover', 'content', 'cta'])],
        ]);

        try {
            $role = $request->input('role');
            $result = $recorder->recordSync($request->user()->id, 'Generate template AI', is_string($role) ? $role : 'shared', fn () => $analyzer->analyze($request->file('file'), $this->slots($request), is_string($role) ? $role : null));
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json([
            'data' => [
                'suggested_name' => $result['name'],
                'logo_detected' => $result['logo_detected'],
                'config' => $result['config'],
            ],
        ]);
    }

    public function refine(Request $request, TemplateDesignAnalyzer $analyzer, JobLogRecorder $recorder): JsonResponse
    {
        $validated = $request->validate([
            'html' => ['sometimes', 'nullable', 'string', 'max:24000'],
            'css' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'layers' => ['sometimes', 'nullable'],
            'instruction' => ['required', 'string', 'max:500'],
            'slots' => ['sometimes', 'nullable'],
            'role' => ['sometimes', 'nullable', 'string', Rule::in(['cover', 'content', 'cta'])],
            'file' => ['sometimes', 'nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
        ]);

        $rawLayers = $request->input('layers');
        if (is_string($rawLayers)) {
            $rawLayers = json_decode($rawLayers, true);
        }
        $hasLayers = is_array($rawLayers) && $rawLayers !== [];

        if (! $hasLayers && (! is_string($validated['html'] ?? null) || ! is_string($validated['css'] ?? null))) {
            throw ValidationException::withMessages([
                'layers' => 'Provide either layers or html/css to refine.',
            ]);
        }

        try {
            $role = $request->input('role');
            $referenceFile = $request->file('file');
            $result = $recorder->recordSync(
                $request->user()->id,
                'Refine template AI',
                Str::limit($validated['instruction'], 60),
                fn () => $hasLayers
                    ? $analyzer->refineLayers(
                        array_values($rawLayers),
                        $validated['instruction'],
                        $this->slots($request),
                        is_string($role) ? $role : null,
                        $referenceFile,
                    )
                    : $analyzer->refine(
                        (string) $validated['html'],
                        (string) $validated['css'],
                        $validated['instruction'],
                        $this->slots($request),
                        is_string($role) ? $role : null,
                        $referenceFile,
                    ),
            );
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json(['data' => $result]);
    }

    /**
     * @return array<string, bool>|null
     */
    private function slots(Request $request): ?array
    {
        $slots = $request->input('slots');

        if (is_string($slots)) {
            $slots = json_decode($slots, true);
        }

        if ($slots === null || $slots === '') {
            return null;
        }

        if (! is_array($slots)) {
            throw ValidationException::withMessages(['slots' => 'The slots must be an object of booleans.']);
        }

        $result = [];

        foreach (['category', 'headline', 'opening', 'handle', 'source'] as $key) {
            if (array_key_exists($key, $slots)) {
                if (! is_bool($slots[$key]) && ! in_array($slots[$key], [0, 1, '0', '1'], true)) {
                    throw ValidationException::withMessages(['slots.'.$key => 'Each slot must be a boolean.']);
                }

                $result[$key] = (bool) $slots[$key];
            }
        }

        return $result;
    }

    public function uploadFrame(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:png,webp', 'max:10240'],
        ]);

        $file = $request->file('file');
        $mime = @mime_content_type($file->getRealPath()) ?: '';

        if (! in_array($mime, ['image/png', 'image/webp'], true) || @getimagesize($file->getRealPath()) === false) {
            throw ValidationException::withMessages(['file' => 'The frame must be a PNG or WebP image.']);
        }

        $extension = $mime === 'image/webp' ? 'webp' : 'png';
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $path = $file->storeAs('media/templates', Str::ulid().'.'.$extension, $disk);

        return response()->json([
            'data' => [
                'path' => $path,
                'url' => '/storage/'.$path,
            ],
        ], 201);
    }

    public function uploadAsset(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:png,webp,jpg,jpeg', 'max:5120'],
        ]);

        $file = $request->file('file');
        $realPath = $file->getRealPath();
        $mime = is_string($realPath) ? (@mime_content_type($realPath) ?: '') : '';
        $dimensions = is_string($realPath) ? @getimagesize($realPath) : false;

        if (! in_array($mime, ['image/png', 'image/webp', 'image/jpeg'], true) || ! is_array($dimensions)) {
            throw ValidationException::withMessages(['file' => 'The logo must be a PNG, WebP, or JPEG image.']);
        }

        $extension = match ($mime) {
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            default => 'png',
        };
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $path = $file->storeAs('media/templates/assets', Str::ulid().'.'.$extension, $disk);

        return response()->json([
            'data' => [
                'path' => $path,
                'url' => '/storage/'.$path,
                'width' => (int) $dimensions[0],
                'height' => (int) $dimensions[1],
            ],
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function mergeConfig(array $config): array
    {
        $sanitizer = app(TemplateHtmlSanitizer::class);

        if (is_string($config['html'] ?? null)) {
            $config['html'] = $sanitizer->sanitizeHtml($config['html']);
        }

        if (is_string($config['css'] ?? null)) {
            $config['css'] = $sanitizer->sanitizeAndScopeCss($config['css']);
        }

        foreach (['cover', 'content', 'cta'] as $role) {
            if (! is_array($config['roles'][$role] ?? null)) {
                continue;
            }

            if (is_string($config['roles'][$role]['html'] ?? null)) {
                $config['roles'][$role]['html'] = $sanitizer->sanitizeHtml($config['roles'][$role]['html']);
            }

            if (is_string($config['roles'][$role]['css'] ?? null)) {
                $config['roles'][$role]['css'] = $sanitizer->sanitizeAndScopeCss($config['roles'][$role]['css']);
            }
        }

        return array_replace_recursive(self::DEFAULT_CONFIG, $config);
    }
}
