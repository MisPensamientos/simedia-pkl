<?php

namespace App\Enums;

/**
 * Whether a news item is national or tied to one city.
 *
 * The wire values are lowercase because the scraper in `narvia-v1-fe` writes its fixture that way,
 * and the TypeScript type keeps the same spelling.
 */
enum NewsScope: string
{
    case National = 'national';
    case Local = 'local';
}
