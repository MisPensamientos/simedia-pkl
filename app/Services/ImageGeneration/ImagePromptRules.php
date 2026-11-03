<?php

namespace App\Services\ImageGeneration;

/**
 * The prompt rules every generated scene is held to.
 *
 * These exist because the model draws text badly: a poster that reads half-right is worse than one
 * that reads clean, so the scene is asked for with no lettering at all and the copy is composited by
 * the template instead.
 */
final class ImagePromptRules
{
    public const TEXT_FREE = 'No text, no letters, no words, no numbers, no signage, no captions, no watermarks anywhere in the image.';

    public const SQUARE_COMPOSITION = 'Square composition, subject centred, generous margins, nothing important near the edges.';

    public const NEGATIVE_EN = 'Avoid: text, lettering, logos, watermarks, distorted faces, extra limbs, blurry subjects, cluttered edges.';

    public const FINAL_REMINDER = 'The image must contain no text of any kind.';
}
