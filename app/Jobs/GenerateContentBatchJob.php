<?php

namespace App\Jobs;

use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Enums\ContentType;
use App\Enums\ImageStyle;
use App\Enums\VersionSource;
use App\Exceptions\ImageProviderQuotaExhaustedException;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\ContentBatchItem;
use App\Models\ContentVersion;
use App\Services\Ai\RiverTextGenerator;
use App\Services\Content\CtaCopy;
use App\Services\Content\GeneratedCopyNormalizer;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GeneratedImageStore;
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    public function __construct(public readonly int $batchId) {}

    public function handle(RiverTextGenerator $generator): void
    {
        $batch = ContentBatch::query()->with('items.account')->find($this->batchId);

        if ($batch === null) {
            return;
        }

        $batch->forceFill(['status' => 'running'])->save();
        $quotaExhausted = false;

        foreach ($batch->items as $item) {
            if ($item->status === 'completed') {
                continue;
            }

            $this->generateItem($batch, $item, $generator, $quotaExhausted);
        }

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

    private function generateItem(
        ContentBatch $batch,
        ContentBatchItem $item,
        RiverTextGenerator $generator,
        bool &$quotaExhausted,
    ): void {
        $item->forceFill(['status' => 'running', 'error' => null])->save();

        try {
            $account = $item->account;
            $format = $batch->format === ContentType::Carousel->value ? ContentType::Carousel : ContentType::SingleImage;
            $slideCount = $format === ContentType::Carousel ? (int) ($batch->slide_count ?? 3) : 1;
            $imageStyle = ImageStyle::tryFrom((string) ($batch->image_style ?? '')) ?? ImageStyle::Photo;
            $referenceLabel = $item->reference_label ?? $batch->reference_label;
            $referenceSummary = $item->reference_summary ?? $batch->reference_summary;
            $referenceUrl = $item->reference_url ?? $batch->reference_url;
            $referenceImage = $item->reference_image ?? $batch->reference_image;
            $output = $generator->generate([
                'scope' => 'all',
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
            ]);

            $headline = $this->text($output['headline'] ?? null, 'headline');
            $caption = $this->text($output['caption'] ?? null, 'caption');
            $opening = $this->text($output['supporting_text'] ?? null, 'supporting_text');
            $category = mb_substr((string) ($output['cover_category'] ?? 'NEWS'), 0, 24);
            $hashtags = $this->tags($output['hashtags'] ?? []);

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
                $referenceLabel,
                $referenceImage,
                $referenceUrl,
            ): array {
                $content = new Content([
                    'batch_id' => $batch->id,
                    'title' => $referenceLabel,
                    'content_type' => $format,
                    'aspect' => '4/5',
                    'media_url' => $referenceImage,
                    'news_source' => $batch->reference_type,
                    'news_url' => $referenceUrl,
                    'image_style' => $imageStyle,
                ]);
                $content->user_id = $batch->user_id;
                $content->save();

                $version = $content->versions()->create([
                    'label' => 'Versi AI #1',
                    'source' => VersionSource::Ai,
                    'headline' => $headline,
                    'caption' => $caption,
                    'hashtags' => $hashtags,
                    'supporting_text' => $opening,
                    'cover_category' => $category,
                    'cover_handle' => $account?->displayHandle(),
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
                $this->drawCarouselSlides(
                    $created['content'],
                    $created['version'],
                    $slideCount,
                    $imageStyle,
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
        ?string $referenceImage,
        bool &$quotaExhausted,
    ): void {
        $urls = is_array($version->slide_media_urls) ? $version->slide_media_urls : array_fill(0, $slideCount, null);
        $urls = array_pad($urls, $slideCount, null);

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
                if ($wait > 0 && $wait <= 15) {
                    sleep($wait);
                    $wait = $limiter->reserve();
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

    private function text(mixed $value, string $field): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException("The AI returned no {$field}.");
        }

        return $value;
    }

    private function tags(mixed $value): array
    {
        if (! is_array($value)) {
            throw new RuntimeException('The AI returned no hashtags.');
        }

        $tags = array_values(array_filter($value, fn (mixed $tag): bool => is_string($tag) && $tag !== ''));

        if ($tags === []) {
            throw new RuntimeException('The AI returned no hashtags.');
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
}
