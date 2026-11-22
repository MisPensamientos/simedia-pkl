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
            ImageStyle::Reportage => [
                'style' => 'press photograph, wide angle, candid framing',
                'palette' => 'true colour, mildly desaturated',
                'lighting' => 'on-camera flash mixed with available light',
                'texture' => 'visible grain, slightly uneven focus',
            ],
            ImageStyle::Editorial => [
                'style' => 'magazine editorial photograph, composed and clean',
                'palette' => 'restrained palette with one strong accent',
                'lighting' => 'soft directional light, controlled shadows',
                'texture' => 'smooth detail, shallow depth of field',
            ],
            ImageStyle::FilmNoir => [
                'style' => 'film noir still, black and white',
                'palette' => 'monochrome, silver highlights, black shadow',
                'lighting' => 'hard key light, venetian blind shadow, deep darkness',
                'texture' => 'coarse grain, smoke and haze',
            ],
            ImageStyle::TealOrange => [
                'style' => 'blockbuster film still, anamorphic framing',
                'palette' => 'teal shadows against warm orange highlights',
                'lighting' => 'backlit rim, glowing practical sources',
                'texture' => 'subtle lens flare, clean sharp detail',
            ],
            ImageStyle::GoldenHour => [
                'style' => 'photograph at golden hour, backlit silhouette edges',
                'palette' => 'amber, honey and soft brown',
                'lighting' => 'low warm sun, long shadows, atmospheric glow',
                'texture' => 'warm haze, gentle bloom',
            ],
            ImageStyle::ComicInk => [
                'style' => 'comic book illustration, bold ink outlines',
                'palette' => 'limited primaries with halftone dots',
                'lighting' => 'flat colour with hard cast shadow',
                'texture' => 'halftone screen, paper grain',
            ],
            ImageStyle::Watercolor => [
                'style' => 'watercolour painting, loose wet-on-wet edges',
                'palette' => 'soft translucent washes',
                'lighting' => 'even paper light, no harsh shadow',
                'texture' => 'visible paper tooth, pigment bleeding',
            ],
            ImageStyle::MinistryPoster => [
                'style' => 'government information poster, flat vector shapes',
                'palette' => 'institutional blue, white and one warm accent',
                'lighting' => 'flat graphic light, no gradient',
                'texture' => 'clean solid fills, generous empty space for type',
            ],
        };
    }
}
