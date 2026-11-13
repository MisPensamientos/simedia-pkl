<?php

namespace App\Enums;

/**
 * Output ratio. `4/5` is the default; Reels use `9/16` for their cover. A template renders at any
 * ratio the draft asks for.
 */
enum ContentAspect: string
{
    case Portrait = '4/5';
    case Square = '1/1';
    case Wide = '16/9';
    case Reels = '9/16';
}
