<?php

namespace App\Services\ImageGeneration;

use App\Models\Content;
use App\Models\ContentVersion;
use App\Services\Ai\RiverTextGenerator;
use Illuminate\Support\Str;
use Throwable;

/** Decides from the story text whether the fixed public-figure scene should be used. */
final class ImageSubjectPlanner
{
    public function __construct(private readonly RiverTextGenerator $generator) {}

    public function plan(Content $content, ContentVersion $version): ImageSubjectPlan
    {
        try {
            $answer = $this->generator->generate($this->context($content, $version), $this->systemPrompt());
        } catch (Throwable) {
            return new ImageSubjectPlan(false, null, 'classifier unavailable');
        }

        $hasPublicFigure = ($answer['has_public_figure'] ?? false) === true
            || ($answer['has_public_figure'] ?? null) === 1
            || ($answer['has_public_figure'] ?? null) === 'true';
        $kind = $answer['subject_kind'] ?? null;
        $subjectKind = in_array($kind, ['politician', 'public_figure', 'none'], true)
            ? $kind
            : ($hasPublicFigure ? 'public_figure' : 'none');
        $name = is_string($answer['subject_name'] ?? null) ? trim($answer['subject_name']) : '';
        $reason = is_string($answer['reason'] ?? null) ? trim($answer['reason']) : '';

        return new ImageSubjectPlan(
            $hasPublicFigure,
            $name !== '' ? Str::limit($name, 120, '') : null,
            Str::limit($reason !== '' ? $reason : 'classifier answered', 300, ''),
            $subjectKind,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function context(Content $content, ContentVersion $version): array
    {
        return [
            'title' => $content->title,
            'source' => $content->news_source,
            'url' => $content->news_url,
            'headline' => $version->headline,
            'supporting_text' => $version->supporting_text,
            'caption' => $version->caption,
            'slide_headlines' => $version->slide_headlines,
            'slide_bodies' => $version->slide_bodies,
        ];
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
You classify Indonesian social-media story context for an image job.
Return ONLY valid JSON with exactly these keys:
{"has_public_figure":true|false,"subject_kind":"politician"|"public_figure"|"none","subject_name":string|null,"reason":string}

Set has_public_figure to true only when the story is about a named official, politician, public authority, or celebrity who is the subject of the story.
Set subject_kind to politician for presidents, ministers, governors, mayors, legislators, party officials, or political candidates; public_figure for celebrities, athletes, religious leaders, or other public figures; none otherwise.
A generic crowd, bystander, unnamed person, place, weather event, object, or policy without a named subject is false.
Do not infer a name from the image; use only the supplied text.
Do not invent facts, names, or titles.
Keep subject_name to the name or office named in the text, or null.
PROMPT;
    }
}
