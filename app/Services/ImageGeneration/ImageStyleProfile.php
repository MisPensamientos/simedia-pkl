<?php

namespace App\Services\ImageGeneration;

use App\Enums\ImageStyle;

/**
 * The per-style words handed to the image provider.
 *
 * Cloudflare's model has no native style parameter, so style reaches it as prose. Ported from
 * `narvia-v1/app/Services/ImageGeneration/ImageStyleProfile.php`, in English because the prompt is.
 */
final class ImageStyleProfile
{
    /**
     * @return array{style: string, palette: string, lighting: string, texture: string}
     */
    public function for(ImageStyle $style): array
    {
        return match ($style) {
            ImageStyle::Photo => [
                'style' => 'documentary photograph, natural framing, unposed subjects',
                'palette' => 'muted natural colour',
                'lighting' => 'available daylight, soft shadows',
                'texture' => 'fine film grain, true-to-life detail',
            ],
            ImageStyle::Realistic => [
                'style' => 'realistic photograph, neutral composition',
                'palette' => 'neutral, true-to-life colour',
                'lighting' => 'even, diffuse light',
                'texture' => 'sharp detail, no stylisation',
            ],
            ImageStyle::Anime => [
                'style' => 'anime illustration, clean linework',
                'palette' => 'flat saturated colour',
                'lighting' => 'bright, high-contrast highlights',
                'texture' => 'smooth cel shading',
            ],
            ImageStyle::Cinematic => [
                'style' => 'cinematic still, wide lens',
                'palette' => 'teal shadows and warm highlights',
                'lighting' => 'dramatic contrast, practical light sources',
                'texture' => 'shallow depth of field, gentle bloom',
            ],
            ImageStyle::Digital => [
                'style' => 'digital painting',
                'palette' => 'rich, blended colour',
                'lighting' => 'painterly light with visible brush direction',
                'texture' => 'smooth gradients, soft edges',
            ],
            ImageStyle::ThreeD => [
                'style' => 'three-dimensional render',
                'palette' => 'clean material colour',
                'lighting' => 'soft global illumination',
                'texture' => 'matte surfaces, subtle reflections',
            ],
            ImageStyle::Cyberpunk => [
                'style' => 'cyberpunk scene, dense city detail',
                'palette' => 'neon magenta and cyan',
                'lighting' => 'neon rim light, deep shadow',
                'texture' => 'wet reflective surfaces, atmospheric haze',
            ],
            ImageStyle::Fantasy => [
                'style' => 'fantasy illustration',
                'palette' => 'muted earth tones with a single jewel accent',
                'lighting' => 'atmospheric haze, god rays',
                'texture' => 'painterly detail, soft focus at depth',
            ],
        };
    }
}
