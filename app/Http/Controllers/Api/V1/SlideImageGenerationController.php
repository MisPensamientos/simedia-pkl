<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Enums\ContentAspect;
use App\Enums\ContentType;
use App\Enums\ImageStyle;
use App\Exceptions\ImageProviderQuotaExhaustedException;
use App\Exceptions\ImageProviderRateLimitedException;
use App\Exceptions\ImageProviderUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSlideImageRequest;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GeneratedImageStore;
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Generates one slide image on demand without requiring a saved draft.
 *
 * Used by the Detail Media tab ("Draw this slide") in both manual mode and unsaved drafts, as well
 * as Single Image posts where the carousel batch endpoint does not apply.
 */
class SlideImageGenerationController extends Controller
{
    public function store(
        StoreSlideImageRequest $request,
        CloudflareImageGenerator $generator,
        ImageBatchRateLimiter $limiter,
        ImagePromptBuilder $promptBuilder,
        ImagePromptGuard $promptGuard,
        GeneratedImageStore $store,
    ): JsonResponse {
        abort_unless(
            (bool) config('services.image_generation.enabled', true) && $generator->isConfigured(),
            503,
            'The image provider is not configured.',
        );

        $wait = $limiter->reserve();
        if ($wait > 0) {
            return response()->json([
                'message' => "The image provider is busy. Try again in {$wait} seconds.",
            ], 429);
        }

        $validated = $request->validated();
        $aspect = ContentAspect::tryFrom((string) ($validated['aspect'] ?? '')) ?? ContentAspect::Portrait;
        $style = ImageStyle::tryFrom((string) ($validated['style'] ?? '')) ?? ImageStyle::Photo;
        $role = (string) ($validated['role'] ?? 'single');
        $slideIndex = (int) ($validated['slide_index'] ?? 0);
        $scene = isset($validated['prompt']) && trim((string) $validated['prompt']) !== ''
            ? trim((string) $validated['prompt'])
            : null;
        $headline = trim((string) ($validated['headline'] ?? ''));
        $body = trim((string) ($validated['body'] ?? ''));
        $caption = trim((string) ($validated['caption'] ?? ''));

        $isCarousel = $role !== 'single';
        $slideCount = $isCarousel ? max($slideIndex + 1, $role === 'cta' ? 2 : 1) : 1;
        $slideBodies = array_fill(0, $slideCount, '');
        $slideBodies[$slideIndex] = $body;

        $content = new Content([
            'title' => $headline !== '' ? $headline : ($scene ?? 'Visual slide'),
            'content_type' => $isCarousel ? ContentType::Carousel : ContentType::SingleImage,
            'aspect' => $aspect,
            'image_style' => $style,
        ]);

        $version = new ContentVersion([
            'headline' => $headline,
            'supporting_text' => $role === 'cover' || $role === 'single' ? $body : '',
            'caption' => $caption,
            'slide_bodies' => $isCarousel ? $slideBodies : null,
        ]);

        $prompt = $promptBuilder->build(
            $content,
            $version,
            $isCarousel ? $slideIndex : 0,
            $style,
            scene: $scene,
            anonymousPeople: $slideIndex >= 1,
        );
        $promptGuard->assertSafe($prompt);

        try {
            $image = $generator->generate(new ImageGenerationInput(
                prompt: $prompt,
                aspect: $aspect,
                style: $style,
            ));
        } catch (ImageProviderQuotaExhaustedException $exception) {
            return response()->json(['message' => $exception->getMessage()], 429);
        } catch (ImageProviderRateLimitedException $exception) {
            return response()->json(['message' => $exception->getMessage()], 429);
        } catch (ImageProviderUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        $stored = $store->storeJpeg($this->encodeJpeg($image->contents));

        return response()->json([
            'data' => [
                'url' => $stored['url'],
            ],
        ]);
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
}
