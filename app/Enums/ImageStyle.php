<?php

namespace App\Enums;

/** Image style choices the wizard offers, sent back as `image_style`. */
enum ImageStyle: string
{
    case Photo = 'photo';
    case Realistic = 'realistic';
    case Anime = 'anime';
    case Cinematic = 'cinematic';
    case Digital = 'digital';
    case ThreeD = '3d';
    case Cyberpunk = 'cyberpunk';
    case Fantasy = 'fantasy';
}
