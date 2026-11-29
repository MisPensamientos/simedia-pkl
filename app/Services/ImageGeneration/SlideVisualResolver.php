<?php

namespace App\Services\ImageGeneration;

use App\Contracts\ImageGeneration\GeneratedImage;
use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Enums\ImageStyle;
use App\Models\Content;
use App\Models\ContentVersion;
use RuntimeException;

/**
 * Shared slide visual resolution (Google Images scraping, Cloudflare AI generation, and safe JPEG
 * re-encoding) used by both single-content image batches and multi-account content batches.
 */
final class SlideVisualResolver
{
    private const MAX_IMAGE_PIXELS = 40_000_000;

    private const JPEG_QUALITY = 90;

    public function __construct(
        private readonly GoogleImageQueryBuilder $queryBuilder,
        private readonly GoogleImageScraper $scraper,
        private readonly CloudflareImageGenerator $imageGenerator,
        private readonly ImagePromptBuilder $promptBuilder,
        private readonly ImagePromptGuard $promptGuard,
        private readonly GeneratedImageStore $store,
    ) {}

    public function isAiAvailable(): bool
    {
        return (bool) config('services.image_generation.enabled', true) && $this->imageGenerator->isConfigured();
    }

    /**
     * @param  array<int, mixed>  $existingUrls
     * @param  list<string>  $usedUrls
     * @param  list<array{full: string, inner: string}>  $usedHashes
     * @param  list<string>  $usedThumbnails
     */
    public function seedGoogleMedia(
        array $existingUrls,
        array &$usedUrls,
        array &$usedHashes,
        array &$usedThumbnails,
    ): void {
        $this->scraper->seedExistingMedia($existingUrls, $usedUrls, $usedHashes, $usedThumbnails);
    }

    public function buildGoogleStoryQuery(Content $content, ContentVersion $version): string
    {
        return $this->queryBuilder->buildStoryQuery($content, $version);
    }

    /**
     * @param  list<string>  $usedUrls
     * @param  list<array{full: string, inner: string}>  $usedHashes
     * @param  list<string>  $usedThumbnails
     */
    public function fetchGoogleSlideUrl(
        Content $content,
        ContentVersion $version,
        int $slideIndex,
        array &$usedUrls,
        array &$usedHashes,
        array &$usedThumbnails,
        string $sharedQuery,
    ): string {
        $query = $this->queryBuilder->build($content, $version, $slideIndex);
        $slideContext = $this->slideContext($content, $version, $slideIndex);

        $image = $this->scraper->fetch(
            $query,
            $usedUrls,
            $usedHashes,
            $usedThumbnails,
            $slideContext !== '' ? $slideContext : $query,
            $sharedQuery,
        );

        return $this->storeImage($image);
    }

    public function generateAiSlideUrl(
        Content $content,
        ContentVersion $version,
        int $slideIndex,
        ImageStyle $style,
    ): string {
        $prompt = $this->promptBuilder->build(
            $content,
            $version,
            $slideIndex,
            $style,
            anonymousPeople: $slideIndex >= 1,
        );
        $this->promptGuard->assertSafe($prompt);

        $image = $this->imageGenerator->generate(new ImageGenerationInput(
            prompt: $prompt,
            aspect: $content->aspect,
            style: $style,
        ));

        return $this->storeImage($image);
    }

    public function storeImage(GeneratedImage $image): string
    {
        $stored = $this->store->storeJpeg($this->encodeJpeg($image->contents));

        return $stored['url'];
    }

    public function encodeJpeg(string $contents): string
    {
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw new RuntimeException('The image from the provider could not be read.');
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 1 || $height < 1 || ($width * $height) > self::MAX_IMAGE_PIXELS) {
            imagedestroy($image);

            throw new RuntimeException('The image from the provider had invalid dimensions.');
        }

        ob_start();
        $ok = imagejpeg($image, null, self::JPEG_QUALITY);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        if (! $ok || ! is_string($jpeg) || $jpeg === '') {
            throw new RuntimeException('The image from the provider could not be encoded.');
        }

        return $jpeg;
    }

    private function slideContext(Content $content, ContentVersion $version, int $slideIndex): string
    {
        return trim(implode(' — ', array_filter([
            $version->slide_headlines[$slideIndex] ?? null,
            $version->slide_bodies[$slideIndex] ?? null,
            $content->title,
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '')));
    }
}
