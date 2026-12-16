<?php

namespace App\Jobs;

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
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\SlideVisualResolver;
use App\Services\Sentiment\StancePrompt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Generates one draft per account from the batch's references, drawing AI slides for carousels. */
class GenerateContentBatchJob implements ShouldQueue
{
    use Queueable;

    private const MAX_RATE_LIMIT_WAIT_SECONDS = 65;

    private const MAX_RATE_LIMIT_ATTEMPTS = 3;

    private const DEFAULT_FRAMING = [
        'fit' => 'cover',
        'x' => 50,
        'y' => 50,
        'zoom' => 1,
    ];

    /**
     * Distinct writing angles rotated across accounts in a multi-account batch so every account
     * publishes genuinely varied wording while keeping the exact same factual context.
     *
     * @var list<string>
     */
    private const ACCOUNT_VARIATION_ANGLES = [
        'Lead langsung ke fakta inti secara ringkas, lugas, dan to-the-point.',
        'Buka dari sudut dampak praktis atau manfaat langsung bagi pembaca sehari-hari.',
        'Gunakan gaya bercerita singkat yang hangat dan mudah dipahami audiens umum.',
        'Soroti poin atau angka kunci di awal, lalu uraikan konteks besarnya.',
        'Gunakan nada informatif-percakapan seperti reporter menjelaskan ke rekan kerja.',
        'Tekankan mengapa topik ini penting diikuti sekarang dan apa implikasinya ke depan.',
        'Awali dari gambaran suasana atau visual utama yang langsung terasa dekat dengan pembaca.',
        'Susun kalimat singkat yang padat konteks dan tutup dengan pertanyaan diskusi yang segar.',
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
        /** @var list<array{headline: string, opening: string}> $priorVariations */
        $priorVariations = [];

        foreach ($batch->items as $itemIndex => $item) {
            if ($item->status === 'completed') {
                continue;
            }

            if ($processed > 0 && $paceMs > 0) {
                Sleep::usleep($paceMs * 1000);
            }

            $this->generateItem($batch, $item, $generator, $quotaExhausted, $itemIndex, $priorVariations);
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

                $this->generateItem($batch, $item, $generator, $quotaExhausted, $processed + $index, $priorVariations);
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

    /**
     * @param  list<array{headline: string, opening: string}>  $priorVariations
     */
    private function generateItem(
        ContentBatch $batch,
        ContentBatchItem $item,
        GoogleAiTextGenerator $generator,
        bool &$quotaExhausted,
        int $itemIndex = 0,
        array &$priorVariations = [],
    ): void {
        $item->forceFill(['status' => 'running', 'error' => null])->save();

        try {
            $account = $item->account;
            $format = match ($batch->format) {
                ContentType::Carousel->value => ContentType::Carousel,
                ContentType::Reels->value => ContentType::Reels,
                default => ContentType::SingleImage,
            };
            /** @var list<array{url: string, kind: string, cover_url?: ?string}> $uploadedMedia */
            $uploadedMedia = is_array($batch->uploaded_media) ? array_values($batch->uploaded_media) : [];
            $hasUploadedMedia = $uploadedMedia !== [];
            $slideCount = $format === ContentType::Carousel
                ? ($hasUploadedMedia && count($uploadedMedia) >= 2 ? count($uploadedMedia) : (int) ($batch->slide_count ?? 3))
                : 1;
            $aspect = $format === ContentType::Reels ? '9/16' : '4/5';
            $imageStyle = ImageStyle::tryFrom((string) ($batch->image_style ?? '')) ?? ImageStyle::Photo;
            $referenceLabel = $item->reference_label ?? $batch->reference_label;
            $referenceSource = $this->resolveReferenceSource($item->reference_source ?? $batch->reference_source, $item->reference_url ?? $batch->reference_url);
            $referenceSummary = $item->reference_summary ?? $batch->reference_summary;
            $referenceUrl = $item->reference_url ?? $batch->reference_url;
            $referenceImage = $hasUploadedMedia
                ? (string) ($uploadedMedia[0]['url'] ?? '')
                : ($item->reference_image ?? $batch->reference_image);

            $instructions = $this->buildItemInstructions(
                $batch->custom_instructions,
                $batch->total,
                $itemIndex,
                $account?->displayHandle(),
                $account?->location,
                $priorVariations,
                $hasUploadedMedia,
            );

            $context = [
                'scope' => 'all',
                'instructions' => $instructions,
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
            $slideMediaUrls = $hasUploadedMedia
                ? array_values(array_map(static fn (array $entry): string => (string) $entry['url'], $uploadedMedia))
                : $validated['slide_media_urls'];
            $slideMediaTypes = $hasUploadedMedia
                ? array_values(array_map(
                    static fn (array $entry): string => ($entry['kind'] ?? 'image') === 'video' ? 'video' : 'image',
                    $uploadedMedia,
                ))
                : null;
            $slideCovers = $hasUploadedMedia
                ? array_values(array_map(
                    static fn (array $entry): ?string => is_string($entry['cover_url'] ?? null) && trim($entry['cover_url']) !== ''
                        ? trim($entry['cover_url'])
                        : null,
                    $uploadedMedia,
                ))
                : null;
            $slideCoverSelected = $hasUploadedMedia
                ? array_values(array_map(
                    static fn (?string $cover): bool => $cover !== null && $cover !== '',
                    $slideCovers ?? [],
                ))
                : null;
            $applyTemplate = $batch->apply_template !== false;
            $slideTemplateEnabled = $hasUploadedMedia ? array_fill(0, $slideCount, $applyTemplate) : null;
            $slideFramings = $hasUploadedMedia ? array_fill(0, $slideCount, self::DEFAULT_FRAMING) : null;

            /** @var array{content: Content, version: ContentVersion} $created */
            $created = DB::transaction(function () use (
                $batch,
                $account,
                $format,
                $aspect,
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
                $slideMediaTypes,
                $slideCovers,
                $slideCoverSelected,
                $slideTemplateEnabled,
                $slideFramings,
                $slideCount,
                $referenceLabel,
                $referenceSource,
                $referenceImage,
                $referenceUrl,
                $hasUploadedMedia,
            ): array {
                $content = new Content([
                    'batch_id' => $batch->id,
                    'title' => $referenceLabel,
                    'content_type' => $format,
                    'aspect' => $aspect,
                    'media_url' => $referenceImage !== '' ? $referenceImage : null,
                    'news_source' => $referenceSource,
                    'news_url' => $referenceUrl,
                    'image_style' => $hasUploadedMedia ? null : $imageStyle,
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
                    'slide_media_types' => $slideMediaTypes,
                    'slide_covers' => $slideCovers,
                    'slide_cover_selected' => $slideCoverSelected,
                    'slide_template_enabled' => $slideTemplateEnabled,
                    'slide_framings' => $slideFramings,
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

            if ($format === ContentType::Carousel && ! $hasUploadedMedia) {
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

            $priorVariations[] = [
                'headline' => $headline,
                'opening' => Str::limit(trim((string) strtok($caption, "\n")), 140),
            ];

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

        /** @var SlideVisualResolver $resolver */
        $resolver = app(SlideVisualResolver::class);

        if ($imageSource === ImageSource::GoogleImage) {
            /** @var list<string> $usedUrls */
            $usedUrls = [];
            /** @var list<array{full: string, inner: string}> $usedHashes */
            $usedHashes = [];
            /** @var list<string> $usedThumbnails */
            $usedThumbnails = [];

            $resolver->seedGoogleMedia($urls, $usedUrls, $usedHashes, $usedThumbnails);
            $sharedQuery = $resolver->buildGoogleStoryQuery($content, $version);

            for ($index = 0; $index < $slideCount; $index++) {
                if (is_string($urls[$index] ?? null) && $urls[$index] !== '') {
                    continue;
                }

                try {
                    $urls[$index] = $resolver->fetchGoogleSlideUrl(
                        $content,
                        $version,
                        $index,
                        $usedUrls,
                        $usedHashes,
                        $usedThumbnails,
                        $sharedQuery,
                    );
                } catch (Throwable $exception) {
                    Log::warning('GenerateContentBatchJob Google slide failed; falling back to reference photo', [
                        'content_id' => $content->id,
                        'slide_index' => $index,
                        'message' => $exception->getMessage(),
                    ]);
                }
            }
        } elseif (! $quotaExhausted && $resolver->isAiAvailable()) {
            /** @var ImageBatchRateLimiter $limiter */
            $limiter = app(ImageBatchRateLimiter::class);

            for ($index = 0; $index < $slideCount; $index++) {
                if (is_string($urls[$index] ?? null) && $urls[$index] !== '') {
                    continue;
                }

                $wait = $limiter->reserve();
                $attempts = 0;
                while ($wait > 0 && $wait <= self::MAX_RATE_LIMIT_WAIT_SECONDS && $attempts < self::MAX_RATE_LIMIT_ATTEMPTS) {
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
                    $urls[$index] = $resolver->generateAiSlideUrl($content, $version, $index, $style);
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
                $category = mb_substr((string) ($output['cover_category'] ?? 'BERITA'), 0, 24);
                $hashtags = app(GeneratedCopyNormalizer::class)->hashtagsFromOutput(
                    $output['hashtags'] ?? [],
                    $caption,
                    $headline,
                    $category,
                );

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

    /** @return array<int, string> */
    private function strings(mixed $value, int $count): array
    {
        if (! is_array($value) || count($value) !== $count) {
            throw new RuntimeException('The AI returned the wrong slide count.');
        }

        return array_map(fn (mixed $entry): string => is_string($entry) ? $entry : '', $value);
    }

    /**
     * Compose per-account variation directives for multi-account batches so each account receives
     * distinct phrasing, opening hook, and angle while keeping the exact same factual context.
     *
     * @param  list<array{headline: string, opening: string}>  $priorVariations
     */
    private function buildItemInstructions(
        ?string $baseInstructions,
        int $totalItems,
        int $itemIndex,
        ?string $accountHandle,
        ?string $accountLocation,
        array $priorVariations,
        bool $hasUploadedMedia,
    ): ?string {
        $parts = [];

        if ($baseInstructions !== null && trim($baseInstructions) !== '') {
            $parts[] = trim($baseInstructions);
        }

        if ($hasUploadedMedia || $totalItems > 1) {
            $angle = self::ACCOUNT_VARIATION_ANGLES[$itemIndex % count(self::ACCOUNT_VARIATION_ANGLES)];
            $variantLine = 'Variasi akun #'.($itemIndex + 1);
            if ($accountHandle !== null && $accountHandle !== '') {
                $variantLine .= " ({$accountHandle}".($accountLocation ? " · {$accountLocation}" : '').')';
            }
            $variantLine .= ": {$angle} Pertahankan konteks dan fakta inti yang persis sama, namun tulis judul, kalimat pembuka, struktur caption, dan pilihan hashtag yang segar dan berbeda dari akun lain.";
            $parts[] = $variantLine;

            if ($priorVariations !== []) {
                $recent = array_slice($priorVariations, -6);
                $avoid = array_map(
                    static fn (array $entry): string => "- Headline: \"{$entry['headline']}\" | Pembuka: \"{$entry['opening']}\"",
                    $recent,
                );
                $parts[] = "Jangan mengulang judul atau kalimat pembuka yang sudah dipakai akun sebelumnya pada batch ini:\n".implode("\n", $avoid);
            }
        }

        return $parts === [] ? null : implode("\n\n", $parts);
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
