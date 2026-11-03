<?php

namespace App\Enums;

/** Who wrote a content version. `AI` is capitalised because the wire value is capitalised. */
enum VersionSource: string
{
    case User = 'User';
    case Ai = 'AI';
}
