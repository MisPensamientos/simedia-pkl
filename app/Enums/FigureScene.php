<?php

namespace App\Enums;

/** One fixed editorial concept for a generated public-figure image. */
enum FigureScene: string
{
    case PressConference = 'press_conference';
    case PoliticalPressConference = 'political_press_conference';
}
