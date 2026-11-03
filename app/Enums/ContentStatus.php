<?php

namespace App\Enums;

/**
 * Content lifecycle. The frontend only knows these two values, and the wire format is the case
 * value, so `Draft` reaches TypeScript as `'Draft'` without a mapping table.
 */
enum ContentStatus: string
{
    case Draft = 'Draft';
    case Published = 'Published';
}
