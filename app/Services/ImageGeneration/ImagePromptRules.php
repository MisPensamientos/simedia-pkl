<?php

namespace App\Services\ImageGeneration;

/**
 * The prompt rules every generated scene is held to.
 *
 * These exist because the model draws text badly: a poster that reads half-right is worse than one
 * that reads clean, so the scene is asked for with no lettering at all and the copy is composited by
 * the template instead.
 *
 * The subject rules stay style-neutral on purpose. A photojournalism clause used to sit here and
 * fought every non-photo style, so camera language now lives only in the style profile.
 */
final class ImagePromptRules
{
    public const TEXT_FREE = 'No text, letters, numerals, signage or watermarks anywhere in the image.';

    /** Placed before the subject so the demographic survives a prompt that gets trimmed from the tail. */
    public const LOCALE_ID = 'Indonesian setting. Southeast Asian features, warm natural skin tones.';

    public const NEVER_DEFAULT_PERSON = 'Do not default to a person or a portrait. Choose the place, object, action or environment the story is actually about.';

    public const SUBJECT_NO_REFERENCE = 'No reference image is supplied. Do not show recognizable faces. Prefer the place, object, action or environment. If a person is needed, show the back, a crop, a silhouette or hands; never a front-facing face.';

    public const SUBJECT_HUMAN_ACTIVITY = 'Ordinary people doing the activity this slide describes. Faces may be visible, but nobody poses for a portrait; nobody resembles a named public figure, politician or celebrity. Distinct faces, correct hands, candid motion. No plastic skin, no extra limbs.';

    public const SQUARE_COMPOSITION = 'Square frame, subject centred, nothing important near the edges.';

    /** The template draws the headline and the caption over the image, so those bands stay quiet. */
    public const COPY_SPACE = 'Keep the top third and the bottom quarter visually calm so the headline and caption stay readable.';

    public const NEGATIVE_EN = 'No text, logos, watermarks, public figures, distorted faces, extra limbs or clutter.';

    public const FINAL_REMINDER = 'The image must contain no text of any kind.';
}
