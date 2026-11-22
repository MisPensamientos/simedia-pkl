<?php

namespace App\Contracts\ImageGeneration;

use App\Enums\ContentAspect;
use App\Enums\ImageStyle;

/**
 * One image request. The object keeps the adapter signature stable as options grow.
 *
 * `aspect` is carried for providers that accept a size. Cloudflare's FLUX.1 [schnell] is square
 * only, so the template crops it. There is no seed: the model rejects any property other than
 * `prompt` and `steps`, so the same prompt can still return a different picture.
 */
final readonly class ImageGenerationInput
{
    public function __construct(
        public string $prompt,
        public ContentAspect $aspect,
        public ImageStyle $style,
    ) {}
}
