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

    public const SUBJECT_WITH_REFERENCE = 'The reference image is the only source of identity. If it shows a public figure or the story\'s subject, preserve that person\'s face, hair, skin tone, and build in the new scene. Do not copy the reference pose. If the reference shows bystanders or unnamed people, show them only from behind or from the side, never facing the camera with a clear face, or blur their faces. If no reference image reaches you, do not show recognizable faces. Never invent a different recognizable person.';

    public const SUBJECT_NO_REFERENCE = 'No reference image is supplied. Do not show recognizable faces. Prefer the place, object, action, or environment from the story. If a person is needed, show only the back or side, a crop, a silhouette, or hands; never a front-facing face, or blur the face.';

    public const FIGURE_PRESS_CONFERENCE = 'A fixed editorial press-conference podium scene: the subject stands behind a dark wooden podium facing the camera, chest-up, formal dark suit, two microphones, neutral government press-room background, blurred journalists and camera flashes in the foreground, soft frontal light. Keep the same pose, the same camera angle, clothing, background, and lighting on every generated image. Only the face, hair, skin tone, and build come from the reference image. Do not copy the reference pose or background. Do not vary the concept between slides.';

    public const FIGURE_POLITICAL_PRESS_CONFERENCE = 'A fixed political press-conference scene: the subject stands behind an official dark wooden podium facing the camera, chest-up, formal dark suit, two microphones, neutral government or party press-room backdrop without logos or lettering, blurred journalists and camera flashes in the foreground, soft frontal light. Keep the same pose, camera angle, clothing, backdrop, and lighting on every generation. Only the face, hair, skin tone, and build come from the reference image. Do not copy the reference pose or background. Do not add flags with text, party logos, or any lettering.';

    public const SUBJECT_HUMAN_ACTIVITY = 'Photojournalistic editorial scene of ordinary people doing the activity described by this slide. People are doing the activity, not posing for a portrait. Each person has clearly different facial features; never repeat, clone, or blend faces between people; nobody resembles the public figure from the cover or the reference image. Natural skin texture, realistic hands and anatomy, candid motion, available light, 35mm documentary framing. Avoid AI slop: no plastic skin, no over-smoothing, no generic stock-photo pose, no exaggerated expressions, no extra limbs, no text, no logos, no watermark.';

    public const POLITICAL_HUMAN_ACTIVITY_SCENE = 'Fixed political-citizen editorial scene in a public place. Activity: {activity}. Medium-wide documentary framing, eye level, available daylight, candid motion. Three to five ordinary citizens, each with clearly different facial features; nobody resembles the political figure from slide 1 or the reference image. Natural skin texture, realistic hands and anatomy, believable clothing, real public-space detail. No podium, no microphones, no party logo, no flag with text, no text, no watermark.';

    public const SQUARE_COMPOSITION = 'Square composition, subject centred, generous margins, nothing important near the edges.';

    public const NEGATIVE_EN = 'Avoid: text, lettering, logos, watermarks, distorted faces, extra limbs, blurry subjects, cluttered edges.';

    public const FINAL_REMINDER = 'The image must contain no text of any kind.';
}
