<?php

namespace App\Enums;

/**
 * Output ratio. `4/5` is the default across the app; a template is a design and renders at either.
 */
enum ContentAspect: string
{
    case Portrait = '4/5';
    case Square = '1/1';
}
