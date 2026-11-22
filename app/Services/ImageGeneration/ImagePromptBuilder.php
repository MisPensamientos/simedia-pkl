<?php

namespace App\Services\ImageGeneration;

use App\Enums\ContentType;
use App\Enums\ImageStyle;
use App\Models\Content;
use App\Models\ContentVersion;
use Illuminate\Support\Str;

/**
 * Builds the prompt for one slide. This is the only place a prompt is written.
 *
 * Deterministic on purpose: the same content, version and slide always produce the same prompt. The
 * picture is not deterministic — FLUX.1 [schnell] on Cloudflare accepts only `prompt` and `steps`,
 * so a retry can still come back different. The provider adapter forwards this prompt verbatim
 * instead of restating it.
 *
 * Scene precedence, strongest first: an explicit `$scene` (tests and tooling), the slide's English
 * visual brief written by the text model, then a fallback built from the story copy.
 *
 * The shot type is added here rather than by the text model, so a carousel always varies its camera
 * distance and no brief can accidentally repeat the same framing twice.
 */
final class ImagePromptBuilder
{
    private const MAX_PROMPT_LENGTH = 1200;

    private const MAX_SCENE_LENGTH = 240;

    /** @var array<string, string> */
    private const SHOT_TYPES = [
        'cover' => 'Wide establishing shot',
        'content' => 'Close-up detail shot',
        'cta' => 'Elevated wide shot',
        'single' => 'Hero shot',
    ];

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

        $scene = $this->firstText(
            $scene,
            $version->slide_visual_briefs[$slideIndex] ?? null,
            $fallbackScene,
        );

        $shot = self::SHOT_TYPES[$role] ?? self::SHOT_TYPES['single'];
        $scene = Str::limit($this->sanitizeScene($scene), self::MAX_SCENE_LENGTH, '…');

        $prompt = implode("\n", [
            '[TEXT-FREE]',
            ImagePromptRules::TEXT_FREE,
            '[SCENE]',
            "{$shot}. {$scene}",
            '[SUBJECT]',
            ImagePromptRules::LOCALE_ID,
            $anonymousPeople ? ImagePromptRules::SUBJECT_HUMAN_ACTIVITY : ImagePromptRules::SUBJECT_NO_REFERENCE,
            ...($anonymousPeople ? [] : [ImagePromptRules::NEVER_DEFAULT_PERSON]),
            '[STYLE]',
            "{$profile['style']}; {$profile['palette']} palette; {$profile['lighting']}; {$profile['texture']}.",
            '[COMPOSITION]',
            ImagePromptRules::SQUARE_COMPOSITION.' '.ImagePromptRules::COPY_SPACE,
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

    private function firstText(mixed ...$values): string
    {
        foreach ($values as $value) {
            $text = $this->text($value);

            if ($text !== null) {
                return $text;
            }
        }

        return 'A scene that fits the story';
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim((string) preg_replace('/\s+/', ' ', $value));

        return $value !== '' ? $value : null;
    }

    /**
     * Story copy never becomes provider directives, and a brief that already names a shot type is
     * stripped of it so the builder's own shot type is not doubled.
     */
    private function sanitizeScene(string $scene): string
    {
        $scene = (string) preg_replace('/(?:^|\s)--(?:style|ar|v|q)(?:\s+|=)[^\s]+/i', ' ', $scene);
        $scene = (string) preg_replace(
            '/^(?:(?:a|an)\s+)?(?:wide|close-?up|medium|aerial|drone|elevated|low|high|overhead|hero|establishing|detail)[\s-]*(?:establishing\s+)?(?:shot|view|frame)\s+(?:of\s+)?/i',
            '',
            $scene,
        );
        $scene = trim((string) preg_replace('/\s+/', ' ', $scene));

        return $scene === '' ? 'A scene that fits the story' : ucfirst($scene);
    }
}
