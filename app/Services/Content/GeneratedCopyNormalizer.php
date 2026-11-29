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
            if (! isset($output['caption']) || ! is_string($output['caption']) || trim($output['caption']) === '') {
                throw new RuntimeException('The AI returned no caption.');
            }

            $fields['caption'] = $this->trimCaption($output['caption']);

            if (array_key_exists('hashtags', $output)) {
                $fields['hashtags'] = $this->normalizeHashtags($this->parseHashtagInput($output['hashtags']));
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

            if (! $lockedStaticFields && array_key_exists('cover_category', $output) && $output['cover_category'] !== null) {
                if (! is_string($output['cover_category'])) {
                    throw new RuntimeException('The AI category label is invalid.');
                }

                $category = trim($output['cover_category']);
                $fields['cover_category'] = $category !== '' ? mb_substr($category, 0, 24) : null;
            }

            $rawTags = array_key_exists('hashtags', $output) ? $this->parseHashtagInput($output['hashtags']) : [];
            $fields['hashtags'] = $this->recoverHashtags(
                $this->normalizeHashtags($rawTags),
                $fields['caption'],
                $fields['headline'],
                $fields['cover_category'],
            );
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

    private function trimCaption(string $caption): string
    {
        $caption = ContentCopyPrompt::sanitizeCaption($caption);

        if (mb_strlen($caption) <= 2200) {
            return $caption;
        }

        $slice = mb_substr($caption, 0, 2190);
        $lastBreak = max((int) mb_strrpos($slice, '.'), (int) mb_strrpos($slice, "\n"), (int) mb_strrpos($slice, ' '));

        return trim($lastBreak > 1500 ? mb_substr($slice, 0, $lastBreak + 1) : $slice);
    }

    /**
     * Accepts hashtags as either an array of strings or a single space/comma-separated string.
     *
     * @return list<string>
     */
    private function parseHashtagInput(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? trim($item) : '',
                $value,
            ), static fn (string $item): bool => $item !== ''));
        }

        if (is_string($value) && trim($value) !== '') {
            $parts = preg_split('/[\s,;]+/u', trim($value)) ?: [];

            return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
        }

        return [];
    }

    /**
     * Normalizes hashtags from raw model output with fallback recovery from caption, headline, and
     * category so single AI and batch AI share the exact same hashtag contract.
     *
     * @return list<string>
     */
    public function hashtagsFromOutput(mixed $value, string $caption = '', string $headline = '', ?string $category = null): array
    {
        $normalized = $this->normalizeHashtags($this->parseHashtagInput($value));

        return $this->recoverHashtags($normalized, $caption, $headline, $category);
    }

    /**
     * Recovers hashtags from inline `#tags` in the caption or keywords from the headline/category
     * when the model omitted or emptied the `hashtags` array.
     *
     * @param  list<string>  $normalized
     * @return list<string>
     */
    private function recoverHashtags(array $normalized, string $caption, string $headline, ?string $category): array
    {
        if ($normalized !== []) {
            return $normalized;
        }

        if (preg_match_all('/#([\p{L}\p{N}_]{2,40})/u', $caption, $matches) > 0) {
            $fromCaption = $this->normalizeHashtags($matches[1]);
            if ($fromCaption !== []) {
                return $fromCaption;
            }
        }

        $stopWords = ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'dengan', 'pada', 'ini', 'itu', 'dalam', 'atau', 'oleh', 'akan', 'telah', 'sudah', 'bisa', 'dapat', 'juga', 'the', 'and', 'for', 'with'];
        $candidates = [];

        if (is_string($category) && trim($category) !== '') {
            $candidates[] = trim($category);
        }

        $words = preg_split('/[^\p{L}\p{N}]+/u', $headline) ?: [];
        foreach ($words as $word) {
            if (mb_strlen($word) >= 3 && ! in_array(mb_strtolower($word), $stopWords, true)) {
                $candidates[] = $word;
            }
            if (count($candidates) >= 5) {
                break;
            }
        }

        $recovered = $this->normalizeHashtags($candidates);

        return $recovered !== [] ? $recovered : ['#Berita', '#Indonesia'];
    }
}
