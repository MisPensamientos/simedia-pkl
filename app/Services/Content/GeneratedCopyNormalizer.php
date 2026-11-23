<?php

namespace App\Services\Content;

use App\Enums\ContentType;
use App\Models\ContentGeneration;
use App\Models\ContentVersion;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Normalizes and validates raw structured AI copy output against the generation scope and source
 * version shape.
 */
final class GeneratedCopyNormalizer
{
    /**
     * @param  array<string, mixed>  $output
     * @return array<string, mixed>
     */
    public function normalize(
        ContentGeneration $generation,
        ContentVersion $source,
        array $output,
        bool $lockedStaticFields,
        int $expectedSlides,
    ): array {
        $scope = $generation->scope;
        $isCarousel = $generation->content->content_type === ContentType::Carousel;

        $fields = [
            'headline' => $source->headline,
            'caption' => $source->caption,
            'hashtags' => $source->hashtags ?? [],
            'supporting_text' => $source->supporting_text,
            'cover_category' => $source->cover_category,
            'slide_headlines' => $source->slide_headlines,
            'slide_bodies' => $source->slide_bodies,
            'slide_visual_briefs' => $source->slide_visual_briefs,
        ];

        if ($scope === 'all' || $scope === 'caption') {
            if (! isset($output['caption']) || ! is_string($output['caption'])) {
                throw new RuntimeException('The AI returned no caption.');
            }

            if (mb_strlen($output['caption']) > 2200) {
                throw new RuntimeException('The AI caption exceeds 2200 characters.');
            }

            $fields['caption'] = $output['caption'];

            if (array_key_exists('hashtags', $output)) {
                $fields['hashtags'] = $this->normalizeHashtags($this->stringArray($output['hashtags'], 'hashtags'));
            }
        }

        if ($scope === 'all') {
            if (! isset($output['headline']) || ! is_string($output['headline']) || trim($output['headline']) === '') {
                throw new RuntimeException('The AI returned no headline.');
            }

            $fields['headline'] = $output['headline'];

            if (! $lockedStaticFields) {
                if (! isset($output['supporting_text']) || ! is_string($output['supporting_text']) || trim($output['supporting_text']) === '') {
                    throw new RuntimeException('The AI returned no opening text.');
                }

                $fields['supporting_text'] = $output['supporting_text'];
            }

            if (! array_key_exists('hashtags', $output)) {
                throw new RuntimeException('The AI returned no hashtags.');
            }

            $fields['hashtags'] = $this->normalizeHashtags($this->stringArray($output['hashtags'], 'hashtags'));

            if ($fields['hashtags'] === []) {
                throw new RuntimeException('The AI returned no hashtags.');
            }

            if (! $lockedStaticFields && array_key_exists('cover_category', $output) && $output['cover_category'] !== null) {
                if (! is_string($output['cover_category']) || mb_strlen($output['cover_category']) > 24) {
                    throw new RuntimeException('The AI category label is invalid.');
                }

                $fields['cover_category'] = $output['cover_category'];
            }
        }

        if (($scope === 'all' || $scope === 'slides') && $isCarousel) {
            if ($expectedSlides < 1) {
                throw new RuntimeException('This content has no slides to generate.');
            }

            $headlines = $this->stringArray($output['slide_headlines'] ?? null, 'slide_headlines');
            $bodies = $this->stringArray($output['slide_bodies'] ?? null, 'slide_bodies');

            if (count($headlines) !== $expectedSlides || count($bodies) !== $expectedSlides) {
                throw new RuntimeException('The AI slide count does not match the content.');
            }

            for ($index = 1; $index < $expectedSlides - 1; $index++) {
                if (trim($headlines[$index]) === '' || trim($bodies[$index]) === '') {
                    throw new RuntimeException('The AI left a content slide empty.');
                }
            }

            if (trim($headlines[$expectedSlides - 1]) === '') {
                throw new RuntimeException('The AI left the closing title empty.');
            }

            if (trim($bodies[$expectedSlides - 1]) === '') {
                throw new RuntimeException('The AI left the closing slide empty.');
            }

            CtaCopy::validate($bodies[$expectedSlides - 1], $generation->content->news_source);

            $fields['slide_headlines'] = $headlines;
            $fields['slide_bodies'] = $bodies;

            $briefs = $this->visualBriefs($output['slide_visual_briefs'] ?? null, $expectedSlides);

            if ($briefs !== null) {
                $fields['slide_visual_briefs'] = $briefs;
            }
        }

        return $fields;
    }

    /**
     * @return list<string>|null
     */
    public function visualBriefs(mixed $value, int $expected): ?array
    {
        if (! is_array($value) || count($value) !== $expected) {
            return null;
        }

        $briefs = [];

        foreach ($value as $entry) {
            if (! is_string($entry)) {
                return null;
            }

            $briefs[] = Str::limit(trim((string) preg_replace('/\s+/', ' ', $entry)), 400, '');
        }

        return $briefs;
    }

    /**
     * @return array<int, string>
     */
    public function stringArray(mixed $value, string $field): array
    {
        if (! is_array($value)) {
            throw new RuntimeException("The AI field {$field} is invalid.");
        }

        $result = [];

        foreach ($value as $entry) {
            if (! is_string($entry)) {
                throw new RuntimeException("The AI field {$field} is invalid.");
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    public function normalizeHashtags(array $tags): array
    {
        $normalized = [];

        foreach ($tags as $tag) {
            $words = array_values(array_filter(
                preg_split('/\s+/u', trim((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $tag))) ?: [],
                static fn (string $word): bool => $word !== '',
            ));

            if ($words === []) {
                continue;
            }

            $clean = count($words) === 1
                ? $words[0]
                : implode('', array_map(
                    static fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1),
                    $words,
                ));

            $key = mb_strtolower($clean);

            if (mb_strlen($clean) < 3 || isset($normalized[$key])) {
                continue;
            }

            $normalized[$key] = '#'.$clean;
        }

        return array_slice(array_values($normalized), 0, 8);
    }
}
