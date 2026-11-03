<?php

namespace App\Enums;

/**
 * Formats the UI offers. `Reels` and `Story` exist in the legacy vocabulary but no control selects
 * them, so they stay out of this enum until a surface asks for them.
 */
enum ContentType: string
{
    case SingleImage = 'Single Image';
    case Carousel = 'Carousel';
}
