<?php

namespace App\Contracts\ImageGeneration;

/** Raw image bytes from a provider. Storage and re-validation stay in the application layer. */
final readonly class GeneratedImage
{
    public function __construct(
        public string $contents,
        public string $mime,
        public int $width,
        public int $height,
        public string $provider,
        public string $model,
    ) {}
}
