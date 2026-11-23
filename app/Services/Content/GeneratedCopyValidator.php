<?php

namespace App\Services\Content;

use App\Enums\ContentType;
use App\Models\ContentGeneration;
use App\Models\ContentVersion;
use App\Services\Sentiment\StancePrompt;
use Illuminate\Support\Facades\Log;

/**
 * Evaluates AI-generated copy for repetition, style rules, topic drift, and weak-copy warnings.
 */
final class GeneratedCopyValidator
{
    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    public function uniquenessViolations(ContentGeneration $generation, ContentVersion $source, array $fields): array
    {
        if ($generation->content->content_type !== ContentType::Carousel) {
            return [];
        }

        if ($generation->scope === 'caption') {
            return (new TextUniqueness)->captionViolations(
                (string) ($fields['caption'] ?? ''),
                array_map('strval', [...($source->slide_headlines ?? []), ...($source->slide_bodies ?? [])]),
            );
        }

        if (! in_array($generation->scope, ['all', 'slides'], true)) {
            return [];
        }

        $uniqueness = new TextUniqueness;

        return array_values(array_unique($uniqueness->violations(
            array_values(array_map('strval', $fields['slide_headlines'] ?? [])),
            array_values(array_map('strval', $fields['slide_bodies'] ?? [])),
            (string) ($fields['caption'] ?? ''),
            array_values(array_map('strval', $fields['hashtags'] ?? [])),
        )));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    public function qualityViolations(
        ContentGeneration $generation,
        ContentVersion $source,
        array $fields,
        bool $lockedStaticFields,
    ): array {
        return [
            ...$this->styleViolations($generation, $fields, $lockedStaticFields),
            ...$this->driftViolations($generation, $source, $fields),
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function warnOnWeakCopy(ContentGeneration $generation, array $fields): void
    {
        $caption = $fields['caption'] ?? null;

        if (is_string($caption) && trim($caption) !== '') {
            $caption = trim($caption);
            $length = mb_strlen($caption);
            $blocks = count(array_filter(
                preg_split('/\R{2,}/u', $caption) ?: [],
                static fn (string $block): bool => trim($block) !== '',
            ));

            if ($length < 500 || $blocks < 3) {
                Log::warning('GenerateContentTextJob: the caption is thinner than the brief asks for.', [
                    'generation_id' => $generation->id,
                    'length' => $length,
                    'blocks' => $blocks,
                ]);
            }
        }

        $dangling = [];

        foreach ((array) ($fields['slide_bodies'] ?? []) as $index => $body) {
            if (is_string($body) && preg_match('/\b(yang|untuk|dalam|dengan|pada|dari|terkait|sepanjang|agar|supaya|karena|sehingga|maupun|serta)\s*[.!?]*$/u', mb_strtolower(trim($body))) === 1) {
                $dangling[] = $index;
            }
        }

        if ($dangling !== []) {
            Log::warning('GenerateContentTextJob: a slide ends on a hanging clause.', [
                'generation_id' => $generation->id,
                'slides' => $dangling,
            ]);
        }
    }

    /** The one sentence both stances argue about. */
    public function claim(ContentVersion $source): string
    {
        $text = trim((string) ($source->supporting_text ?? ''));

        if ($text === '') {
            $text = trim((string) $source->headline);
        }

        $first = trim((string) (preg_split('/(?<=[.!?])\s+/u', $text)[0] ?? $text));

        return mb_substr($first !== '' ? $first : $text, 0, 240);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function styleViolations(ContentGeneration $generation, array $fields, bool $lockedStaticFields): array
    {
        $headlines = array_values(array_map('strval', $fields['slide_headlines'] ?? []));
        $bodies = array_values(array_map('strval', $fields['slide_bodies'] ?? []));

        $violations = (new BannedPhrases)->violations([
            'headline' => (string) ($fields['headline'] ?? ''),
            'opening' => $lockedStaticFields ? '' : (string) ($fields['supporting_text'] ?? ''),
            'slide' => [...$headlines, ...$bodies],
            'caption' => (string) ($fields['caption'] ?? ''),
        ]);

        if ($generation->content->content_type !== ContentType::Carousel || $generation->scope === 'caption') {
            return $violations;
        }

        if (in_array($generation->scope, ['all', 'slides'], true) && trim($bodies[0] ?? '') === '') {
            $violations[] = 'The cover slide has no body. Write one complete sentence for it.';
        }

        foreach ($bodies as $index => $body) {
            $words = array_values(array_filter(preg_split('/\s+/u', trim($body)) ?: []));

            if (count($words) > 35) {
                $violations[] = 'Slide '.($index + 1).' runs to '.count($words).' words. Keep a slide body under 35 words.';
            }
        }

        return $violations;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function driftViolations(ContentGeneration $generation, ContentVersion $source, array $fields): array
    {
        if (StancePrompt::fromInput($generation->input['stance'] ?? null) === null) {
            return [];
        }

        if ($generation->content->content_type !== ContentType::Carousel || $generation->scope === 'caption') {
            return [];
        }

        return (new TextUniqueness)->driftViolations(
            array_values(array_map('strval', $fields['slide_bodies'] ?? [])),
            $this->claim($source).' '.(string) $source->supporting_text,
        );
    }
}
