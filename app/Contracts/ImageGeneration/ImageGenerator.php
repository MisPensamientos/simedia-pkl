<?php

namespace App\Contracts\ImageGeneration;

/**
 * One image provider.
 *
 * An implementation asks for a single image and returns valid bytes; it never stores anything and
 * never records status.
 */
interface ImageGenerator
{
    /** Whether the provider's credentials and minimum configuration are present. */
    public function isConfigured(): bool;

    public function generate(ImageGenerationInput $input): GeneratedImage;
}
