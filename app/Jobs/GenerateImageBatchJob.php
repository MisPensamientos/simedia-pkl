<?php

namespace App\Jobs;

use App\Contracts\ImageGeneration\GeneratedImage;
use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Enums\ContentStatus;
use App\Enums\ImageGenerationBatchStatus;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageSource;
use App\Enums\ImageStyle;
use App\Exceptions\ImageProviderQuotaExhaustedException;
use App\Exceptions\ImageProviderRateLimitedException;
use App\Exceptions\ImageProviderUnavailableException;
use App\Models\Content;
use App\Models\ImageGeneration;
use App\Models\ImageGenerationBatch;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GeneratedImageStore;
use App\Services\ImageGeneration\GoogleImageQueryBuilder;
use App\Services\ImageGeneration\GoogleImageScraper;
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\ImageDraftWriter;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Draws one batch's images, one slide at a time.
 *
 * The job never holds a worker while the quota is spent: it records `waiting` and re-dispatches
 * itself at the right time, so the batch finishes even if the browser is closed. There is exactly
 * one provider, so a provider failure is retried a few times and then reported — there is no second
 * provider to fall back to.
 */
class GenerateImageBatchJob implements ShouldQueue
{
    use Queueable;

    private const MAX_PROVIDER_ATTEMPTS = 3;

    public int $tries = 30;

    public int $timeout = 900;

    public function __construct(public readonly int $batchId)
    {
        $this->onQueue('batch');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->batchId))->releaseAfter(5)->expireAfter(180),
        ];
    }

    public function handle(
        CloudflareImageGenerator $generator,
        GeneratedImageStore $store,
        ImageDraftWriter $writer,
        ImageBatchRateLimiter $limiter,
        ImagePromptBuilder $promptBuilder,
        ImagePromptGuard $guard,
        ?GoogleImageQueryBuilder $googleQueryBuilder = null,
        ?GoogleImageScraper $googleScraper = null,
    ): void {
        /** @var ImageGenerationBatch|null $batch */
        $batch = ImageGenerationBatch::query()
            ->with(['content', 'version', 'images'])
            ->find($this->batchId);

        if (! $batch instanceof ImageGenerationBatch || $batch->status->isTerminal()) {
            return;
        }

        if (! $this->isStillValid($batch)) {
            $this->failBatch($batch, 'The draft or its text version changed. The images were not saved.');

            return;
        }

        $batch->forceFill([
            'status' => ImageGenerationBatchStatus::Processing,
            'error' => null,
        ])->save();

        $pending = $batch->images
            ->where('status', ImageGenerationStatus::Pending)
            ->sortBy('slide_index');

        if ($pending->isEmpty()) {
            $this->finalize($batch);

            return;
        }

        $isGoogleImage = $batch->image_source === ImageSource::GoogleImage;
        $googleQueryBuilder ??= app(GoogleImageQueryBuilder::class);
        $googleScraper ??= app(GoogleImageScraper::class);
        /** @var list<string> $usedGoogleUrls */
        $usedGoogleUrls = is_array($batch->scene_plan['used_google_urls'] ?? null)
            ? array_values(array_filter($batch->scene_plan['used_google_urls'], 'is_string'))
            : [];
        /** @var list<array{full: string, inner: string}> $usedGoogleHashes */
        $usedGoogleHashes = is_array($batch->scene_plan['used_google_hashes'] ?? null)
            ? array_values(array_filter(
                $batch->scene_plan['used_google_hashes'],
                static fn (mixed $item): bool => is_array($item) && is_string($item['full'] ?? null) && is_string($item['inner'] ?? null),
            ))
            : [];

        /** @var list<string> $usedGoogleThumbnails */
        $usedGoogleThumbnails = [];

        if ($isGoogleImage) {
            $existingMedia = is_array($batch->version->slide_media_urls) ? $batch->version->slide_media_urls : [];

            if (! (bool) ($batch->scene_plan['google_seeded'] ?? false)) {
                $googleScraper->seedExistingMedia($existingMedia, $usedGoogleUrls, $usedGoogleHashes, $usedGoogleThumbnails);
                $batch->forceFill([
                    'scene_plan' => array_merge(
                        is_array($batch->scene_plan) ? $batch->scene_plan : [],
                        [
                            'google_seeded' => true,
                            'used_google_urls' => $usedGoogleUrls,
                            'used_google_hashes' => $usedGoogleHashes,
                        ],
                    ),
                ])->save();
            } else {
                // Rebuild in-memory thumbnails from already-stored slide media when resuming a waiting batch.
                $tmpUrls = $usedGoogleUrls;
                $tmpHashes = $usedGoogleHashes;
                $googleScraper->seedExistingMedia($existingMedia, $tmpUrls, $tmpHashes, $usedGoogleThumbnails);
            }
        }

        $sharedGoogleQuery = $isGoogleImage
            ? $googleQueryBuilder->buildStoryQuery($batch->content, $batch->version)
            : '';

        foreach ($pending as $generation) {
            $wait = $limiter->reserve();

            if ($wait > 0) {
                $this->scheduleWaiting($batch, $wait);

                return;
            }

            if ($isGoogleImage) {
                $prompt = $googleQueryBuilder->build($batch->content, $batch->version, $generation->slide_index);
            } else {
                $prompt = $promptBuilder->build(
                    $batch->content,
                    $batch->version,
                    $generation->slide_index,
                    $this->styleFor($batch),
                    anonymousPeople: $generation->slide_index >= 1,
                );
                $guard->assertSafe($prompt);
            }

            $generation->forceFill([
                'status' => ImageGenerationStatus::Processing,
                'prompt' => $prompt,
            ])->save();
            $startedAt = hrtime(true);

            try {
                if ($isGoogleImage) {
                    $slideContext = trim(implode(' — ', array_filter([
                        $batch->version->slide_headlines[$generation->slide_index] ?? null,
                        $batch->version->slide_bodies[$generation->slide_index] ?? null,
                        $batch->content->title,
                    ], static fn (mixed $v): bool => is_string($v) && trim($v) !== '')));

                    $image = $googleScraper->fetch(
                        $prompt,
                        $usedGoogleUrls,
                        $usedGoogleHashes,
                        $usedGoogleThumbnails,
                        $slideContext !== '' ? $slideContext : $prompt,
                        $sharedGoogleQuery,
                    );
                    $batch->forceFill([
                        'scene_plan' => array_merge(
                            is_array($batch->scene_plan) ? $batch->scene_plan : [],
                            [
                                'used_google_urls' => $usedGoogleUrls,
                                'used_google_hashes' => $usedGoogleHashes,
                            ],
                        ),
                    ])->save();
                } else {
                    $image = $generator->generate(new ImageGenerationInput(
                        prompt: $prompt,
                        aspect: $batch->content->aspect,
                        style: $this->styleFor($batch),
                    ));
                }
            } catch (ImageProviderQuotaExhaustedException $exception) {
                $this->failGeneration($batch, $generation, $exception, $startedAt);
                $batch->forceFill(['error' => $exception->getMessage()])->save();

                return;
            } catch (ImageProviderRateLimitedException $exception) {
                $generation->forceFill([
                    'status' => ImageGenerationStatus::Pending,
                    'error' => $exception->getMessage(),
                    'duration_ms' => $this->durationMs($startedAt),
                ])->save();

                $this->scheduleWaiting($batch, $exception->retryAfter ?? max(60, $limiter->availableIn()));

                return;
            } catch (ImageProviderUnavailableException $exception) {
                $this->waitForUnavailable($batch, $generation, $exception, $startedAt);

                return;
            } catch (Throwable $exception) {
                $this->failGeneration($batch, $generation, $exception, $startedAt);

                return;
            }

            try {
                if (! $this->completeGeneration($batch, $generation, $image, $startedAt, $store, $writer)) {
                    return;
                }
            } catch (Throwable $exception) {
                $this->failGeneration($batch, $generation, $exception, $startedAt);

                return;
            }
        }

        $this->finalize($batch);
    }

    public function failed(?Throwable $exception): void
    {
        $batch = ImageGenerationBatch::query()->find($this->batchId);

        if (! $batch instanceof ImageGenerationBatch || $batch->status->isTerminal()) {
            return;
        }

        $this->failBatch($batch, $this->safeMessage($exception ?? new RuntimeException('The image batch failed.')));
    }

    private function completeGeneration(
        ImageGenerationBatch $batch,
        ImageGeneration $generation,
        GeneratedImage $image,
        int $startedAt,
        GeneratedImageStore $store,
        ImageDraftWriter $writer,
    ): bool {
        $stored = $store->storeJpeg($this->encodeJpeg($image->contents));

        $generation->forceFill([
            'status' => ImageGenerationStatus::Completed,
            'output' => [
                'path' => $stored['path'],
                'url' => $stored['url'],
                'width' => $image->width,
                'height' => $image->height,
                'mime' => 'image/jpeg',
                'bytes' => $stored['bytes'],
            ],
            'error' => null,
            'duration_ms' => $this->durationMs($startedAt),
        ])->save();

        if (! $writer->apply($batch, $generation)) {
            $this->failBatch($batch, 'The draft changed while the image was drawn. The image was not attached.');

            return false;
        }

        $batch->forceFill([
            'status' => ImageGenerationBatchStatus::Processing,
        ])->save();

        return true;
    }

    private function waitForUnavailable(
        ImageGenerationBatch $batch,
        ImageGeneration $generation,
        ImageProviderUnavailableException $exception,
        int $startedAt,
    ): void {
        // The counter lives on the batch so a retry that arrives in a fresh worker still knows how
        // many times this provider has already failed.
        $attempts = (int) ($batch->scene_plan['provider_attempts'] ?? 0) + 1;

        $generation->forceFill([
            'status' => ImageGenerationStatus::Pending,
            'error' => $this->safeMessage($exception),
            'duration_ms' => $this->durationMs($startedAt),
        ])->save();

        $batch->forceFill([
            'scene_plan' => array_merge(
                is_array($batch->scene_plan) ? $batch->scene_plan : [],
                ['provider_attempts' => $attempts],
            ),
        ])->save();

        if ($attempts >= self::MAX_PROVIDER_ATTEMPTS) {
            $this->failGeneration($batch, $generation, $exception, $startedAt);

            return;
        }

        $this->scheduleWaiting(
            $batch,
            max($exception->retryAfter ?? 0, $attempts <= 1 ? 30 : 60),
            rateLimited: false,
        );
    }

    private function failGeneration(
        ImageGenerationBatch $batch,
        ImageGeneration $generation,
        Throwable $exception,
        int $startedAt,
    ): void {
        report($exception);

        $generation->forceFill([
            'status' => ImageGenerationStatus::Failed,
            'error' => $this->safeMessage($exception),
            'duration_ms' => $this->durationMs($startedAt),
        ])->save();

        $this->failBatch($batch, 'The image set is incomplete. Some slides were not drawn.');
        $this->markRemainingFailed($batch, $generation->id);
    }

    private function isStillValid(ImageGenerationBatch $batch): bool
    {
        return $batch->content instanceof Content
            && $batch->content->status === ContentStatus::Draft
            && $batch->content->selected_version_id === $batch->version_id
            && ! $batch->content->schedules()->exists();
    }

    private function scheduleWaiting(ImageGenerationBatch $batch, int $seconds, bool $rateLimited = true): void
    {
        $seconds = max(1, $seconds);
        $next = now()->addSeconds($seconds);

        $batch->forceFill([
            'status' => ImageGenerationBatchStatus::Waiting,
            'error' => null,
        ])->save();

        // `next_attempt_at` lives on the schedule, not the row: the delay is what carries it.
        self::dispatch($batch->id)->delay($next);

        if ($rateLimited) {
            Log::info('Image batch waiting for quota.', ['batch_id' => $batch->id, 'seconds' => $seconds]);
        }
    }

    private function finalize(ImageGenerationBatch $batch): void
    {
        $counts = ImageGeneration::query()
            ->where('batch_id', $batch->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $completed = (int) ($counts[ImageGenerationStatus::Completed->value] ?? 0);
        $failed = (int) ($counts[ImageGenerationStatus::Failed->value] ?? 0);
        $total = max(1, $batch->images()->count());

        $status = match (true) {
            $completed > 0 && $failed > 0 => ImageGenerationBatchStatus::Partial,
            $completed > 0 && $completed === $total => ImageGenerationBatchStatus::Completed,
            $completed > 0 => ImageGenerationBatchStatus::Partial,
            default => ImageGenerationBatchStatus::Failed,
        };

        $batch->forceFill([
            'status' => $status,
            'error' => $status === ImageGenerationBatchStatus::Completed
                ? null
                : 'The image set is incomplete. Check the slides that are still empty.',
        ])->save();
    }

    private function failBatch(ImageGenerationBatch $batch, string $message): void
    {
        $this->markRemainingFailed($batch);

        $completed = $batch->images()->where('status', ImageGenerationStatus::Completed)->count();

        $batch->forceFill([
            'status' => $completed > 0
                ? ImageGenerationBatchStatus::Partial
                : ImageGenerationBatchStatus::Failed,
            'error' => Str::limit($message, 500, ''),
        ])->save();
    }

    private function markRemainingFailed(ImageGenerationBatch $batch, ?int $exceptId = null): void
    {
        ImageGeneration::query()
            ->where('batch_id', $batch->id)
            ->where('status', ImageGenerationStatus::Pending)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->update([
                'status' => ImageGenerationStatus::Failed->value,
                'error' => 'Not continued because the batch stopped.',
                'updated_at' => now(),
            ]);
    }

    private function styleFor(ImageGenerationBatch $batch): ImageStyle
    {
        $content = $batch->content;

        return $content instanceof Content && $content->image_style instanceof ImageStyle
            ? $content->image_style
            : ImageStyle::Photo;
    }

    /**
     * Normalise whatever the provider returned into a JPEG.
     *
     * The model answers with PNG; converting here keeps every stored file one format with one
     * extension, and a re-encode strips metadata the model attached.
     */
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

            throw new RuntimeException('The image dimensions from the provider are not supported.');
        }

        $canvas = imagecreatetruecolor($width, $height);

        if ($canvas === false) {
            imagedestroy($image);

            throw new RuntimeException('The image could not be processed.');
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
        imagealphablending($canvas, true);
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
        imageinterlace($canvas, true);

        ob_start();
        $encoded = imagejpeg($canvas, null, 90);
        $jpeg = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($image);

        if ($encoded !== true || ! is_string($jpeg) || $jpeg === '') {
            throw new RuntimeException('The image could not be converted.');
        }

        return $jpeg;
    }

    private function durationMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    private function safeMessage(Throwable $exception): string
    {
        $message = trim((string) preg_replace('/\s+/', ' ', $exception->getMessage()));

        return Str::limit($message !== '' ? $message : 'The image could not be drawn.', 500, '');
    }
}
