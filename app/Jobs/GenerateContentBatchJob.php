<?php

namespace App\Jobs;

use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Enums\ContentType;
use App\Enums\ImageSource;
use App\Enums\ImageStyle;
use App\Enums\VersionSource;
use App\Exceptions\ImageProviderQuotaExhaustedException;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\ContentBatchItem;
use App\Models\ContentVersion;
use App\Services\Ai\GoogleAiTextGenerator;
use App\Services\Content\ContentCopyPrompt;
use App\Services\Content\CtaCopy;
use App\Services\Content\GeneratedCopyNormalizer;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GeneratedImageStore;
use App\Services\ImageGeneration\GoogleImageQueryBuilder;
use App\Services\ImageGeneration\GoogleImageScraper;
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use App\Services\Sentiment\StancePrompt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/** Generates one draft per account from the batch's references, drawing AI slides for carousels. */
class GenerateContentBatchJob implements ShouldQueue
{
    use Queueable;

    private const DEFAULT_FRAMING = [
        'fit' => 'cover',
        'x' => 50,
        'y' => 50,
        'zoom' => 1,
    ];

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $batchId)
    {
        $this->onQueue('batch');
    }

    public function handle(GoogleAiTextGenerator $generator): void
    {
        $batch = ContentBatch::query()->with('items.account')->find($this->batchId);

        if ($batch === null) {
            return;
        }

        $batch->forceFill(['status' => 'running'])->save();
        $quotaExhausted = false;
        $paceMs = max(0, (int) config('services.ninerouter.batch_pace_ms', 1500));
        $processed = 0;

        foreach ($batch->items as $item) {
            if ($item->status === 'completed') {
                continue;
            }

            if ($processed > 0 && $paceMs > 0) {
                Sleep::usleep($paceMs * 1000);
            }

            $this->generateItem($batch, $item, $generator, $quotaExhausted);
            $processed++;
        }

        // One final sweep for items that failed due to transient AI provider limits/outages.
        $retryable = $batch->items()->with('account')->where('status', 'failed')->get()
            ->filter(fn (ContentBatchItem $item): bool => $this->isRetryableError((string) $item->error));

        if ($retryable->isNotEmpty()) {
            $retryPauseMs = max(0, (int) config('services.ninerouter.batch_retry_pause_ms', 10_000));

            if ($retryPauseMs > 0) {
                Sleep::usleep($retryPauseMs * 1000);
            }

            foreach ($retryable as $index => $item) {
                if ($index > 0 && $paceMs > 0) {
                    Sleep::usleep($paceMs * 1000);
                }

                $this->generateItem($batch, $item, $generator, $quotaExhausted);
            }
        }

        $this->finalizeBatch($batch);
    }

    /**
     * Ensures the batch never remains stuck in `running` if the worker kills the job on timeout.
     */
    public function failed(?Throwable $exception): void
    {
        $batch = ContentBatch::query()->find($this->batchId);

        if (! $batch instanceof ContentBatch) {
            return;
        }

        $message = $exception instanceof Throwable && trim($exception->getMessage()) !== ''
            ? mb_substr($exception->getMessage(), 0, 2000)
            : 'The batch generation job timed out.';

        $batch->items()
            ->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => $message]);

        $this->finalizeBatch($batch);
    }

    private function finalizeBatch(ContentBatch $batch): void
    {
        $batch->refresh();
        $completed = $batch->items()->where('status', 'completed')->count();
        $failed = $batch->items()->where('status', 'failed')->count();
        $status = match (true) {
            $failed === 0 => 'completed',
            $completed === 0 => 'failed',
            default => 'partial',
        };

        $batch->forceFill([
            'status' => $status,
            'completed' => $completed,
            'failed' => $failed,
        ])->save();
    }

    private function isRetryableError(string $message): bool
    {
        foreach (['HTTP 429', 'HTTP 500', 'HTTP 502', 'HTTP 503', 'HTTP 504', 'could not be reached', 'returned no text', 'invalid JSON', 'timed out'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function generateItem(
        ContentBatch $batch,
        ContentBatchItem $item,
        GoogleAiTextGenerator $generator,
        bool &$quotaExhausted,
    ): void {
        $item->forceFill(['status' => 'running', 'error' => null])->save();

        try {
            $account = $item->account;
            $format = $batch->format === ContentType::Carousel->value ? ContentType::Carousel : ContentType::SingleImage;
            $slideCount = $format === ContentType::Carousel ? (int) ($batch->slide_count ?? 3) : 1;
            $imageStyle = ImageStyle::tryFrom((string) ($batch->image_style ?? '')) ?? ImageStyle::Photo;
            $referenceLabel = $item->reference_label ?? $batch->reference_label;
            $referenceSource = $this->resolveReferenceSource($item->reference_source ?? $batch->reference_source, $item->reference_url ?? $batch->reference_url);
            $referenceSummary = $item->reference_summary ?? $batch->reference_summary;
            $referenceUrl = $item->reference_url ?? $batch->reference_url;
            $referenceImage = $item->reference_image ?? $batch->reference_image;
            $context = [
                'scope' => 'all',
                'instructions' => $batch->custom_instructions,
                'reference' => [
                    'type' => $batch->reference_type,
                    'title' => $referenceLabel,
                    'summary' => $referenceSummary,
                    'url' => $referenceUrl,
                ],
                'account' => [
                    'handle' => $account?->displayHandle(),
                    'location' => $account?->location,
                ],
                'content' => [
                    'content_type' => $format->value,
                    'slide_count' => $slideCount,
                ],
                'slide_roles' => $slideCount === 1 ? ['single'] : ['cover', ...array_fill(0, max(0, $slideCount - 2), 'content'), 'cta'],
                'cta' => CtaCopy::CONTEXT,
            ];

            $stance = StancePrompt::fromInput($batch->stance);
            $systemPrompt = $stance === null ? null : StancePrompt::system($stance);
            $validated = $this->generateAndValidateItemCopy($generator, $context, $format, $slideCount, $referenceImage, $systemPrompt);
            $headline = $validated['headline'];
            $caption = $validated['caption'];
            $opening = $validated['opening'];
            $category = $validated['category'];
            $hashtags = $validated['hashtags'];
            $slideHeadlines = $validated['slide_headlines'];
            $slideBodies = $validated['slide_bodies'];
            $slideVisualBriefs = $validated['slide_visual_briefs'];
            $slideMediaUrls = $validated['slide_media_urls'];

            /** @var array{content: Content, version: ContentVersion} $created */
            $created = DB::transaction(function () use (
                $batch,
                $account,
                $format,
                $imageStyle,
                $headline,
                $caption,
                $opening,
                $category,
                $hashtags,
                $slideHeadlines,
                $slideBodies,
                $slideVisualBriefs,
                $slideMediaUrls,
                $slideCount,
                $referenceLabel,
                $referenceSource,
                $referenceImage,
                $referenceUrl,
            ): array {
                $content = new Content([
                    'batch_id' => $batch->id,
                    'title' => $referenceLabel,
                    'content_type' => $format,
                    'aspect' => '4/5',
                    'media_url' => $referenceImage,
                    'news_source' => $referenceSource,
                    'news_url' => $referenceUrl,
                    'image_style' => $imageStyle,
                ]);
                $content->user_id = $batch->user_id;
                $content->save();

                $slideShowSource = $referenceSource !== null
                    ? [true, ...array_fill(0, max(0, $slideCount - 1), false)]
                    : null;

                $version = $content->versions()->create([
                    'label' => 'Versi AI #1',
                    'source' => VersionSource::Ai,
                    'headline' => $headline,
                    'caption' => $caption,
                    'hashtags' => $hashtags,
                    'supporting_text' => $opening,
                    'cover_category' => $category,
                    'cover_handle' => $account?->displayHandle(),
                    'show_source' => $referenceSource !== null,
                    'slide_show_source' => $slideShowSource,
                    'slide_headlines' => $slideHeadlines,
                    'slide_bodies' => $slideBodies,
                    'slide_visual_briefs' => $slideVisualBriefs,
                    'slide_media_urls' => $slideMediaUrls,
                    'user_edited' => false,
                ]);

                $content->forceFill(['selected_version_id' => $version->id])->save();

                if ($account !== null) {
                    $content->targets()->create([
                        'instagram_account_id' => $account->id,
                        'template_id' => $account->template_id,
                        'media_urls' => $slideMediaUrls,
                    ]);
                }

                return ['content' => $content, 'version' => $version];
            });

            if ($format === ContentType::Carousel) {
                $imageSource = $batch->image_source instanceof ImageSource ? $batch->image_source : ImageSource::Ai;

                $this->drawCarouselSlides(
                    $created['content'],
                    $created['version'],
                    $slideCount,
                    $imageStyle,
                    $imageSource,
                    $referenceImage,
                    $quotaExhausted,
                );
            }

            $item->forceFill([
                'content_id' => $created['content']->id,
                'status' => 'completed',
            ])->save();
        } catch (Throwable $exception) {
            $item->forceFill([
                'status' => 'failed',
                'error' => mb_substr($exception->getMessage(), 0, 2000),
            ])->save();

            Log::warning('GenerateContentBatchJob item failed', [
                'batch_id' => $batch->id,
                'item_id' => $item->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Draw AI visuals for carousel slides without a reference image (slides 2..N, plus slide 1 if
     * no reference photo exists). Provider errors fall back to the reference photo so text drafts
     * are never lost.
     */
    private function drawCarouselSlides(
        Content $content,
        ContentVersion $version,
        int $slideCount,
        ImageStyle $style,
        ImageSource $imageSource,
        ?string $referenceImage,
        bool &$quotaExhausted,
    ): void {
        $urls = is_array($version->slide_media_urls) ? $version->slide_media_urls : array_fill(0, $slideCount, null);
        $urls = array_pad($urls, $slideCount, null);

        if ($imageSource === ImageSource::GoogleImage) {
            /** @var GoogleImageQueryBuilder $queryBuilder */
            $queryBuilder = app(GoogleImageQueryBuilder::class);
            /** @var GoogleImageScraper $scraper */
            $scraper = app(GoogleImageScraper::class);
            /** @var GeneratedImageStore $store */
            $store = app(GeneratedImageStore::class);

            /** @var list<string> $usedUrls */
            $usedUrls = [];
            /** @var list<array{full: string, inner: string}> $usedHashes */
            $usedHashes = [];
            /** @var list<string> $usedThumbnails */
            $usedThumbnails = [];

            $scraper->seedExistingMedia($urls, $usedUrls, $usedHashes, $usedThumbnails);
            $sharedQuery = $queryBuilder->buildStoryQuery($content, $version);

            for ($index = 0; $index < $slideCount; $index++) {
                if (is_string($urls[$index] ?? null) && $urls[$index] !== '') {
                    continue;
                }

                try {
                    $query = $queryBuilder->build($content, $version, $index);
                    $slideContext = trim(implode(' — ', array_filter([
                        $version->slide_headlines[$index] ?? null,
                        $version->slide_bodies[$index] ?? null,
                        $content->title,
                    ], static fn (mixed $v): bool => is_string($v) && trim($v) !== '')));

                    $image = $scraper->fetch(
                        $query,
                        $usedUrls,
                        $usedHashes,
                        $usedThumbnails,
                        $slideContext !== '' ? $slideContext : $query,
                        $sharedQuery,
                    );

                    $stored = $store->storeJpeg($this->encodeJpeg($image->contents));
                    $urls[$index] = $stored['url'];
                } catch (Throwable $exception) {
                    Log::warning('GenerateContentBatchJob Google slide failed; falling back to reference photo', [
                        'content_id' => $content->id,
                        'slide_index' => $index,
                        'message' => $exception->getMessage(),
                    ]);
                }
            }
        } else {
            /** @var CloudflareImageGenerator $imageGenerator */
            $imageGenerator = app(CloudflareImageGenerator::class);

            if (! $quotaExhausted && (bool) config('services.image_generation.enabled', true) && $imageGenerator->isConfigured()) {
                /** @var ImageBatchRateLimiter $limiter */
                $limiter = app(ImageBatchRateLimiter::class);
                /** @var ImagePromptBuilder $promptBuilder */
                $promptBuilder = app(ImagePromptBuilder::class);
                /** @var ImagePromptGuard $promptGuard */
                $promptGuard = app(ImagePromptGuard::class);
                /** @var GeneratedImageStore $store */
                $store = app(GeneratedImageStore::class);

                for ($index = 0; $index < $slideCount; $index++) {
                    if (is_string($urls[$index] ?? null) && $urls[$index] !== '') {
                        continue;
                    }

                    $wait = $limiter->reserve();
                    $attempts = 0;
                    while ($wait > 0 && $wait <= 65 && $attempts < 3) {
                        Sleep::sleep($wait);
                        $wait = $limiter->reserve();
                        $attempts++;
                    }

                    if ($wait > 0) {
                        Log::warning('GenerateContentBatchJob skipped AI slide due to rate limit', [
                            'content_id' => $content->id,
                            'slide_index' => $index,
                            'wait_seconds' => $wait,
                        ]);
                        break;
                    }

                    try {
                        $prompt = $promptBuilder->build(
                            $content,
                            $version,
                            $index,
                            $style,
                            anonymousPeople: $index >= 1,
                        );
                        $promptGuard->assertSafe($prompt);

                        $image = $imageGenerator->generate(new ImageGenerationInput(
                            prompt: $prompt,
                            aspect: $content->aspect,
                            style: $style,
                        ));

                        $stored = $store->storeJpeg($this->encodeJpeg($image->contents));
                        $urls[$index] = $stored['url'];
                    } catch (ImageProviderQuotaExhaustedException $exception) {
                        $quotaExhausted = true;

                        Log::warning('GenerateContentBatchJob image quota exhausted; falling back to reference photo', [
                            'content_id' => $content->id,
                            'slide_index' => $index,
                            'message' => $exception->getMessage(),
                        ]);
                        break;
                    } catch (Throwable $exception) {
                        Log::warning('GenerateContentBatchJob AI slide failed; falling back to reference photo', [
                            'content_id' => $content->id,
                            'slide_index' => $index,
                            'message' => $exception->getMessage(),
                        ]);
                    }
                }
            }
        }

        // Fill any remaining empty slots with the reference photo when available so the carousel
        // can still be rendered and edited immediately.
        if ($referenceImage !== null && $referenceImage !== '') {
            for ($index = 0; $index < $slideCount; $index++) {
                if (! is_string($urls[$index] ?? null) || $urls[$index] === '') {
                    $urls[$index] = $referenceImage;
                }
            }
        }

        $finalUrls = array_values($urls);
        $framings = array_fill(0, $slideCount, self::DEFAULT_FRAMING);

        $version->forceFill([
            'slide_media_urls' => $finalUrls,
            'slide_framings' => $framings,
        ])->save();

        if (($content->media_url === null || $content->media_url === '') && is_string($finalUrls[0] ?? null)) {
            $content->forceFill(['media_url' => $finalUrls[0]])->save();
        }

        $content->targets()->update(['media_urls' => $finalUrls]);
    }

    private function encodeJpeg(string $contents): string
    {
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw new RuntimeException('The image from the provider could not be read.');
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 1 || $height < 1 || ($width * $height) > 40_000_000) {
            imagedestroy($image);

            throw new RuntimeException('The image from the provider had invalid dimensions.');
        }

        ob_start();
        $ok = imagejpeg($image, null, 90);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        if (! $ok || ! is_string($jpeg) || $jpeg === '') {
            throw new RuntimeException('The image from the provider could not be encoded.');
        }

        return $jpeg;
    }

    /**
     * Generate copy for one batch item with one automatic repair pass if structural/CTA validation fails.
     *
     * @param  array<string, mixed>  $context
     * @return array{
     *     headline: string,
     *     caption: string,
     *     opening: string,
     *     category: string,
     *     hashtags: list<string>,
     *     slide_headlines: ?list<string>,
     *     slide_bodies: ?list<string>,
     *     slide_visual_briefs: ?list<string>,
     *     slide_media_urls: ?list<?string>
     * }
     */
    private function generateAndValidateItemCopy(
        GoogleAiTextGenerator $generator,
        array $context,
        ContentType $format,
        int $slideCount,
        ?string $referenceImage,
        ?string $systemPrompt = null,
    ): array {
        $lastError = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $payload = $lastError === null
                ? $context
                : [
                    ...$context,
                    'repair_instructions' => "Your previous draft failed validation: {$lastError}. Return a complete valid JSON object that fixes this issue.",
                ];

            $output = $generator->generate($payload, $systemPrompt);

            try {
                $headline = $this->text($output['headline'] ?? null, 'headline');
                $caption = ContentCopyPrompt::sanitizeCaption($this->text($output['caption'] ?? null, 'caption'));
                $opening = $this->text($output['supporting_text'] ?? null, 'supporting_text');
                $category = mb_substr((string) ($output['cover_category'] ?? 'NEWS'), 0, 24);
                $hashtags = $this->tags($output['hashtags'] ?? [], $caption, $headline, $category);

                $slideHeadlines = null;
                $slideBodies = null;
                $slideVisualBriefs = null;
                $slideMediaUrls = $referenceImage ? [$referenceImage] : null;

                if ($format === ContentType::Carousel) {
                    $slideHeadlines = $this->strings($output['slide_headlines'] ?? null, $slideCount);
                    $slideBodies = $this->strings($output['slide_bodies'] ?? null, $slideCount);
                    $slideVisualBriefs = app(GeneratedCopyNormalizer::class)->visualBriefs(
                        $output['slide_visual_briefs'] ?? null,
                        $slideCount,
                    );

                    if (trim($slideHeadlines[$slideCount - 1]) === '') {
                        throw new RuntimeException('The AI left the closing title empty.');
                    }

                    CtaCopy::validate($slideBodies[$slideCount - 1]);

                    // Slide 1 keeps the reference photo when available; slides 2..N start empty so AI
                    // image generation fills them (falling back to the reference photo if unavailable).
                    $slideMediaUrls = array_fill(0, $slideCount, null);
                    if ($referenceImage !== null && $referenceImage !== '') {
                        $slideMediaUrls[0] = $referenceImage;
                    }
                }

                return [
                    'headline' => $headline,
                    'caption' => $caption,
                    'opening' => $opening,
                    'category' => $category,
                    'hashtags' => $hashtags,
                    'slide_headlines' => $slideHeadlines,
                    'slide_bodies' => $slideBodies,
                    'slide_visual_briefs' => $slideVisualBriefs,
                    'slide_media_urls' => $slideMediaUrls,
                ];
            } catch (RuntimeException $exception) {
                $lastError = $exception->getMessage();

                if ($attempt === 2 || str_starts_with($lastError, 'Google AI Studio')) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException($lastError ?? 'The AI could not produce a valid draft.');
    }

    private function text(mixed $value, string $field): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException("The AI returned no {$field}.");
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function tags(mixed $value, string $caption = '', string $headline = '', string $category = ''): array
    {
        $raw = [];

        if (is_string($value)) {
            $raw = preg_split('/[\s,]+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } elseif (is_array($value)) {
            foreach ($value as $entry) {
                if (! is_string($entry) || trim($entry) === '') {
                    continue;
                }

                foreach (preg_split('/[\s,]+/u', trim($entry), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    $raw[] = $part;
                }
            }
        }

        $tags = $this->normalizeTags($raw);

        if ($tags === [] && $caption !== '' && preg_match_all('/#([\p{L}\p{N}_]{2,32})/u', $caption, $matches) > 0) {
            $tags = $this->normalizeTags($matches[1]);
        }

        if ($tags === []) {
            $candidates = [];

            if (trim($category) !== '') {
                $candidates[] = $category;
            }

            foreach (preg_split('/[^\p{L}\p{N}]+/u', $headline, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                if (mb_strlen($word) >= 4) {
                    $candidates[] = $word;
                }
                if (count($candidates) >= 4) {
                    break;
                }
            }

            $tags = $this->normalizeTags($candidates);
        }

        return $tags !== [] ? $tags : ['#Berita', '#Informasi'];
    }

    /**
     * @param  array<int, string>  $tokens
     * @return list<string>
     */
    private function normalizeTags(array $tokens): array
    {
        $seen = [];
        $tags = [];

        foreach ($tokens as $token) {
            $cleaned = preg_replace('/[^\p{L}\p{N}_]+/u', '', ltrim(trim($token), '#'));
            if (! is_string($cleaned) || mb_strlen($cleaned) < 2) {
                continue;
            }

            $cleaned = mb_substr($cleaned, 0, 32);
            $lower = mb_strtolower($cleaned);
            if (isset($seen[$lower])) {
                continue;
            }

            $seen[$lower] = true;
            $tags[] = '#'.$cleaned;

            if (count($tags) >= 8) {
                break;
            }
        }

        return $tags;
    }

    /** @return array<int, string> */
    private function strings(mixed $value, int $count): array
    {
        if (! is_array($value) || count($value) !== $count) {
            throw new RuntimeException('The AI returned the wrong slide count.');
        }

        return array_map(fn (mixed $entry): string => is_string($entry) ? $entry : '', $value);
    }

    private function resolveReferenceSource(?string $explicit, ?string $url): ?string
    {
        $trimmed = trim((string) ($explicit ?? ''));
        $trimmed = trim((string) preg_replace('/^sumber\s*:\s*/i', '', $trimmed));

        if ($trimmed !== '' && ! in_array(strtolower($trimmed), ['national', 'local', 'instagram'], true)) {
            return mb_substr($trimmed, 0, 100);
        }

        if ($url !== null && $url !== '') {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = preg_replace('/^(?:www|m)\./', '', $host) ?? $host;

            if ($host !== '' && ! str_contains($host, 'instagram.com')) {
                return mb_substr(ucfirst($host), 0, 100);
            }
        }

        return null;
    }
}
