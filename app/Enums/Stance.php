<?php

namespace App\Enums;

/** The direction of a draft the operator asked for; the post's class is a separate fact. */
enum Stance: string
{
    case Contra = 'contra';
    case Pro = 'pro';
}
