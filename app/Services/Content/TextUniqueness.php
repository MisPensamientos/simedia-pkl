<?php

namespace App\Services\Content;

/** Rejects copy that repeats itself across slides or between a slide and the caption. */
final class TextUniqueness
{
    private const SHINGLE_WORDS = 6;

    private const OVERLAP_LIMIT = 0.6;

    /**
     * @param  array<int, string>  $headlines
     * @param  array<int, string>  $bodies
     * @param  array<int, string>  $hashtags
     * @return list<string>
     */
    public function violations(array $headlines, array $bodies, string $caption, array $hashtags): array
    {
        $violations = [];
        $seenHeadlines = [];
        $seenBodies = [];
        $bodyShingles = [];

        foreach ($headlines as $index => $headline) {
            $normalized = $this->normalize($headline);

            if ($normalized !== '' && isset($seenHeadlines[$normalized])) {
                $violations[] = "Slides {$seenHeadlines[$normalized]} and {$index} repeat the same headline.";
            }

            if ($normalized !== '') {
                $seenHeadlines[$normalized] = $index;
            }
        }

        foreach ($bodies as $index => $body) {
            $normalized = $this->normalize($body);

            if ($normalized !== '' && isset($seenBodies[$normalized])) {
                $violations[] = "Slides {$seenBodies[$normalized]} and {$index} repeat the same body.";
            }

            if ($normalized !== '') {
                $seenBodies[$normalized] = $index;
                $bodyShingles[$index] = $this->shingles($normalized);
            }
        }

        foreach ($bodyShingles as $left => $leftShingles) {
            foreach ($bodyShingles as $right => $rightShingles) {
                if ($right <= $left || $leftShingles === [] || $rightShingles === []) {
                    continue;
                }

                $overlap = count(array_intersect($leftShingles, $rightShingles)) / max(1, min(count($leftShingles), count($rightShingles)));

                if ($overlap > self::OVERLAP_LIMIT) {
                    $violations[] = "Slides {$left} and {$right} overlap too closely.";
                }
            }
        }

        $captionSentences = $this->sentences($caption);
        $slideSentences = [];

        foreach ([...$headlines, ...$bodies] as $slideText) {
            foreach ($this->sentences($slideText) as $sentence) {
                $slideSentences[$sentence] = true;
            }
        }

        foreach ($captionSentences as $sentence) {
            if ($sentence !== '' && isset($slideSentences[$sentence])) {
                $violations[] = 'The caption repeats a sentence from a slide.';

                break;
            }
        }

        $seenTags = [];

        foreach ($hashtags as $tag) {
            $normalized = mb_strtolower(trim($tag));

            if ($normalized !== '' && isset($seenTags[$normalized])) {
                $violations[] = "The hashtag {$tag} is repeated.";

                break;
            }

            $seenTags[$normalized] = true;
        }

        return array_values(array_unique($violations));
    }

    /** @param array<int, string> $slideTexts @return list<string> */
    public function captionViolations(string $caption, array $slideTexts): array
    {
        $slideSentences = [];

        foreach ($slideTexts as $text) {
            foreach ($this->sentences($text) as $sentence) {
                $slideSentences[$sentence] = true;
            }
        }

        foreach ($this->sentences($caption) as $sentence) {
            if ($sentence !== '' && isset($slideSentences[$sentence])) {
                return ['The caption repeats a sentence from a slide.'];
            }
        }

        return [];
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower($value);
        $value = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * @return list<string>
     */
    private function sentences(string $value): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', $value) ?: [$value];
        $sentences = array_map(fn (string $part): string => $this->normalize($part), $parts);

        return array_values(array_filter($sentences, fn (string $sentence): bool => $sentence !== ''));
    }

    /**
     * @return list<string>
     */
    private function shingles(string $value): array
    {
        $words = explode(' ', $value);

        if (count($words) < self::SHINGLE_WORDS) {
            return [];
        }

        $shingles = [];

        for ($index = 0; $index <= count($words) - self::SHINGLE_WORDS; $index++) {
            $shingles[] = implode(' ', array_slice($words, $index, self::SHINGLE_WORDS));
        }

        return $shingles;
    }
}
