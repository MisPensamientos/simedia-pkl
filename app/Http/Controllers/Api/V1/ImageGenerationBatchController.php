<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\ImageGenerationBatchStatus;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageSource;
use App\Enums\ImageStyle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreImageGenerationBatchRequest;
use App\Http\Resources\Api\V1\ImageGenerationBatchResource;
use App\Jobs\GenerateImageBatchJob;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Models\ImageGeneration;
use App\Models\ImageGenerationBatch;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GoogleImageQueryBuilder;
use App\Services\ImageGeneration\GoogleImageScraper;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Image batches for one carousel text version.
 *
 * The endpoint creates the batch and its slide rows, then hands the work to the queue. `waiting` is
 * a batch state, not an HTTP status: the endpoint answers 202 and the client polls the batch.
 */
class ImageGenerationBatchController extends Controller
{
    public function store(
        StoreImageGenerationBatchRequest $request,
        Content $content,
        ImagePromptBuilder $promptBuilder,
        ImagePromptGuard $promptGuard,
        CloudflareImageGenerator $generator,
        GoogleImageQueryBuilder $googleQueryBuilder,
        GoogleImageScraper $googleScraper,
    ): JsonResponse {
        abort_unless((bool) config('services.image_generation.enabled'), 503, 'Image generation is not enabled.');

        $validated = $request->validated();
        $imageSource = ImageSource::tryFrom((string) ($validated['image_source'] ?? '')) ?? ImageSource::Ai;

        $this->assertEditableTarget($content, $imageSource);

        /** @var ContentVersion|null $version */
        $version = $content->versions()->find($validated['version_id']);

        if (! $version instanceof ContentVersion) {
            throw ValidationException::withMessages([
                'version_id' => 'That text version does not belong to this content.',
            ]);
        }

        if ($content->selected_version_id !== $version->id) {
            throw ValidationException::withMessages([
                'version_id' => 'Select this text version before drawing its images.',
            ]);
        }

        $indexes = array_values(array_unique(array_map(
            static fn (mixed $index): int => (int) $index,
            $validated['slide_indexes'],
        )));
        sort($indexes);

        $slideCount = $content->content_type === ContentType::SingleImage
            ? 1
            : max(2, min(5, count($version->slide_bodies ?? $version->slide_headlines ?? [])));
        $urls = is_array($version->slide_media_urls) ? $version->slide_media_urls : [];
        // Replacing a picture the operator already has is an explicit request, never a side effect
        // of asking for the slide again.
        $replace = (bool) ($validated['replace'] ?? false);

        foreach ($indexes as $index) {
            if ($index >= $slideCount) {
                throw ValidationException::withMessages([
                    'slide_indexes' => 'The slide position is outside this content.',
                ]);
            }

            if (! $replace && is_string($urls[$index] ?? null) && $urls[$index] !== '') {
                throw ValidationException::withMessages([
                    'slide_indexes' => "Slide {$index} already has media.",
                ]);
            }
        }

        $active = $content->imageBatches()
            ->whereIn('status', [
                ImageGenerationBatchStatus::Pending->value,
                ImageGenerationBatchStatus::Processing->value,
                ImageGenerationBatchStatus::Waiting->value,
            ])
            ->exists();

        abort_if($active, 409, 'An image batch for this content is still running.');

        $providerReady = $imageSource === ImageSource::GoogleImage
            ? $googleScraper->isConfigured()
            : $generator->isConfigured();

        abort_unless($providerReady, 503, 'The image provider is not configured.');

        $style = ImageStyle::tryFrom((string) ($validated['style'] ?? ''))
            ?? $content->image_style
            ?? ImageStyle::Photo;
        $styles = (array) ($validated['styles'] ?? []);

        $prompts = [];

        foreach ($indexes as $index) {
            if ($imageSource === ImageSource::GoogleImage) {
                $prompts[$index] = $googleQueryBuilder->build($content, $version, $index);

                continue;
            }

            // A per-slide override wins over the content's style; the whole batch keeps its own.
            $slideStyle = ImageStyle::tryFrom((string) ($styles[$index] ?? $styles[(string) $index] ?? '')) ?? $style;
            $prompt = $promptBuilder->build($content, $version, $index, $slideStyle, anonymousPeople: $index >= 1);
            $promptGuard->assertSafe($prompt);
            $prompts[$index] = $prompt;
        }

        $batch = DB::transaction(function () use ($content, $version, $imageSource, $indexes, $prompts, $request): ImageGenerationBatch {
            /** @var ImageGenerationBatch $batch */
            $batch = new ImageGenerationBatch;
            $batch->forceFill([
                'content_id' => $content->id,
                'user_id' => $request->user()->id,
                'version_id' => $version->id,
                'status' => ImageGenerationBatchStatus::Pending,
                'image_source' => $imageSource,
                'slide_count' => count($indexes),
                'scene_plan' => null,
                'error' => null,
            ])->save();

            foreach ($indexes as $index) {
                ImageGeneration::query()->create([
                    'batch_id' => $batch->id,
                    'status' => ImageGenerationStatus::Pending,
                    'slide_index' => $index,
                    'prompt' => $prompts[$index],
                ]);
            }

            return $batch;
        });

        GenerateImageBatchJob::dispatch($batch->id);

        return ImageGenerationBatchResource::make($batch->load('images'))
            ->response()
            ->setStatusCode(202);
    }

    public function show(Request $request, Content $content, ImageGenerationBatch $batch): ImageGenerationBatchResource
    {
        abort_unless($batch->content_id === $content->id, 404);

        return ImageGenerationBatchResource::make($batch->load('images'));
    }

    /**
     * Images are only for a draft that has not been queued for publication.
     */
    protected function assertEditableTarget(Content $content, ImageSource $imageSource): void
    {
        $allowedTypes = $imageSource === ImageSource::GoogleImage
            ? [ContentType::Carousel, ContentType::SingleImage]
            : [ContentType::Carousel];

        if (! in_array($content->content_type, $allowedTypes, true)) {
            throw ValidationException::withMessages([
                'content_type' => 'Image batches are only available for Carousel.',
            ]);
        }

        if ($content->status !== ContentStatus::Draft) {
            abort(409, 'AI can only be used on a draft.');
        }

        if ($content->schedules()->exists()) {
            abort(409, 'A content that already has a publication cannot use AI.');
        }
    }
}
