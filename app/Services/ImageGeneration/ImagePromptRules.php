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

    public const NEVER_DEFAULT_PERSON = 'Do not default to a person or a portrait. Choose the place, object, action, or environment the story is actually about.';

    public const SUBJECT_NO_REFERENCE = 'No reference image is supplied. Do not show recognizable faces. Prefer the place, object, action, or environment from the story. If a person is needed, show only the back or side, a crop, a silhouette, or hands; never a front-facing face, or blur the face.';

    public const SUBJECT_HUMAN_ACTIVITY = 'Photojournalistic editorial scene of ordinary people doing the activity described by this slide. Faces may be visible. People are doing the activity, not posing for a portrait. Each person is an ordinary unnamed adult with clearly different facial features; never repeat, clone, or blend faces between people; nobody resembles a named public figure, politician, celebrity, or the person on the cover. Natural skin texture, realistic hands and anatomy, candid motion, available light, 35mm documentary framing. Avoid AI slop: no plastic skin, no over-smoothing, no generic stock-photo pose, no exaggerated expressions, no extra limbs, no text, no logos, no watermark.';

    public const SQUARE_COMPOSITION = 'Square composition, subject centred, generous margins, nothing important near the edges.';

    public const NEGATIVE_EN = 'Avoid: text, lettering, logos, watermarks, named public figures, recognizable likenesses, distorted faces, extra limbs, blurry subjects, cluttered edges.';

    public const FINAL_REMINDER = 'The image must contain no text of any kind.';
}
