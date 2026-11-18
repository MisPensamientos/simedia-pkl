<?php

namespace App\Services\ImageGeneration;

use App\Enums\ContentType;
use App\Enums\ImageStyle;
use App\Models\Content;
use App\Models\ContentVersion;
use Illuminate\Support\Str;

/**
 * Builds the prompt for one slide.
 *
 * Deterministic on purpose: the same content and slide always produce the same prompt, so a retry
 * asks the provider for the same picture rather than a surprise. Ported from
 * `narvia-v1/app/Services/ImageGeneration/ImagePromptBuilder.php`, minus the optional scene override
 * the upstream project fed from a second model call.
 *
 * The `[TEXT-FREE]` block sits first and last so an adapter that trims the prompt cannot drop it.
 */
final class ImagePromptBuilder
{
    private const MAX_PROMPT_LENGTH = 1900;

    public function __construct(private readonly ImageStyleProfile $profiles) {}

    public function build(Content $content, ContentVersion $version, int $slideIndex, ImageStyle $style, ?string $scene = null, bool $anonymousPeople = false): string
    {
        $profile = $this->profiles->for($style);
        $role = $this->role($content->content_type, $version, $slideIndex);
        $body = $this->text($version->slide_bodies[$slideIndex] ?? null)
            ?? ($role === 'cover' ? $this->text($version->supporting_text) : null)
            ?? $this->text($version->caption)
            ?? 'A scene that fits the story';

        $title = $this->text($content->title) ?? $this->text($version->headline) ?? 'this story';

        $fallbackScene = match ($role) {
            'cover' => "An opening visual for {$title}. {$body}",
            'cta' => "A closing visual for {$title}. {$body}",
            default => "A supporting visual for {$title}. {$body}",
        };

        $scene = $scene !== null && trim($scene) !== ''
            ? $this->sanitizeScene($scene)
            : $this->sanitizeScene($fallbackScene);

        $prompt = implode("\n", [
            '[TEXT-FREE]',
            ImagePromptRules::TEXT_FREE,
            '[SCENE]',
            Str::limit($scene, 430, '…'),
            '[SUBJECT]',
            $anonymousPeople ? ImagePromptRules::SUBJECT_HUMAN_ACTIVITY : ImagePromptRules::SUBJECT_NO_REFERENCE,
            ...($anonymousPeople ? [] : [ImagePromptRules::NEVER_DEFAULT_PERSON]),
            '[STYLE]',
            "Visual style: {$profile['style']}.",
            "Palette: {$profile['palette']}. Light: {$profile['lighting']}. Texture: {$profile['texture']}.",
            '[COMPOSITION]',
            ImagePromptRules::SQUARE_COMPOSITION,
            '[NEGATIVE]',
            ImagePromptRules::NEGATIVE_EN,
        ]);

        $maxCoreLength = self::MAX_PROMPT_LENGTH - strlen(ImagePromptRules::FINAL_REMINDER) - 1;

        return Str::limit($prompt, $maxCoreLength, '')."\n".ImagePromptRules::FINAL_REMINDER;
    }

    /**
     * Which slide this is, in the vocabulary the style profile uses.
     */
    private function role(ContentType $type, ContentVersion $version, int $index): string
    {
        if ($type !== ContentType::Carousel) {
            return 'single';
        }

        $count = max(3, min(5, count($version->slide_bodies ?? $version->slide_headlines ?? [])));

        if ($index === 0) {
            return 'cover';
        }

        return $index === $count - 1 ? 'cta' : 'content';
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim((string) preg_replace('/\s+/', ' ', $value));

        return $value !== '' ? $value : null;
    }

    /** Story copy never becomes provider directives: `--style` and friends are stripped. */
    private function sanitizeScene(string $scene): string
    {
        $scene = (string) preg_replace('/(?:^|\s)--(?:style|ar|v|q)(?:\s+|=)[^\s]+/i', ' ', $scene);
        $scene = trim((string) preg_replace('/\s+/', ' ', $scene));

        return $scene === '' ? 'A scene that fits the story' : $scene;
    }
}
