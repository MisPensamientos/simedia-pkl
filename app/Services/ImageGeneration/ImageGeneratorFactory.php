<?php

namespace App\Services\ImageGeneration;

use App\Contracts\ImageGeneration\ImageGenerator;
use App\Enums\ImageProvider;

/**
 * Resolves the image adapter.
 *
 * One provider, so this is a lookup rather than a strategy chain: a fallback list with a single
 * member only invites the reader to look for a second one.
 */
class ImageGeneratorFactory
{
    public function for(ImageProvider $provider): ImageGenerator
    {
        return match ($provider) {
            ImageProvider::Cloudflare => new CloudflareImageGenerator,
        };
    }

    public function default(): ImageGenerator
    {
        return $this->for(ImageProvider::Cloudflare);
    }
}
