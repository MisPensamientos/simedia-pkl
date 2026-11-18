<?php

namespace App\Contracts\ImageGeneration;

use App\Enums\ContentAspect;
use App\Enums\ImageStyle;

/** One image request. The object keeps the adapter signature stable as options grow. */
final readonly class ImageGenerationInput
{
    public function __construct(
        public string $prompt,
        public ContentAspect $aspect,
        public ImageStyle $style,
        public ?string $referenceImageUrl = null,
        public ?string $model = null,
    ) {}
}
