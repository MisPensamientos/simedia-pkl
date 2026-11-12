<?php

namespace App\Enums;

/**
 * Formats the UI offers. `Story` exists in the legacy vocabulary but no control selects it, so it
 * stays out of this enum until a surface asks for it.
 */
enum ContentType: string
{
    case SingleImage = 'Single Image';
    case Carousel = 'Carousel';
    case Reels = 'Reels';
}
