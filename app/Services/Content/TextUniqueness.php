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
                $snippet = mb_substr($sentence, 0, 80);
                $violations[] = "The caption repeats a sentence from a slide (\"{$snippet}\"). Rewrite that sentence in the caption with fresh wording.";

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
     * Copy that stops naming anyone the source names has drifted into general comment.
     *
     * Kept to a plurality of slides on purpose: one short slide can carry an argument without a
     * name, but a draft where most slides name nothing has stopped following the story.
     *
     * @param  array<int, string>  $bodies
     * @return list<string>
     */
    public function driftViolations(array $bodies, string $source): array
    {
        $anchors = $this->anchors($source);

        if ($anchors['words'] === [] && $anchors['numbers'] === []) {
            return [];
        }

        $filled = 0;
        $drifting = [];

        foreach ($bodies as $index => $body) {
            $text = trim((string) $body);

            if ($text === '') {
                continue;
            }

            $filled++;

            if (! $this->namesAnAnchor($text, $anchors)) {
                $drifting[] = $index + 1;
            }
        }

        if ($filled < 2 || count($drifting) < max(2, (int) ceil($filled / 2))) {
            return [];
        }

        return ['Slides '.implode(', ', $drifting).' name no person, institution, place, or figure from the source. Anchor each one in a name or a number the source gives instead of general comment.'];
    }

    /**
     * Proper nouns and figures the source actually uses.
     *
     * @return array{words: list<string>, numbers: list<string>}
     */
    private function anchors(string $source): array
    {
        preg_match_all('/\b\p{Lu}[\p{L}\-]{2,}\b/u', $source, $words);
        preg_match_all('/\b\d[\d.,]*\b/u', $source, $numbers);

        $stop = [
            'Meski', 'Dalam', 'Untuk', 'Dengan', 'Pada', 'Dari', 'Kepada', 'Namun', 'Sementara', 'Sedangkan',
            'Mereka', 'Bahkan', 'Karena', 'Setelah', 'Sebelum', 'Saat', 'Ketika', 'Adapun', 'Kemudian',
            'Pihak', 'Warga', 'Massa', 'Kegiatan', 'Kunjungan', 'Berita', 'Update', 'Sumber', 'Hanya',
        ];

        return [
            'words' => array_values(array_unique(array_diff($words[0] ?? [], $stop))),
            'numbers' => array_values(array_unique($numbers[0] ?? [])),
        ];
    }

    /** @param array{words: list<string>, numbers: list<string>} $anchors */
    private function namesAnAnchor(string $text, array $anchors): bool
    {
        $lower = mb_strtolower($text);

        foreach ($anchors['words'] as $word) {
            if (mb_strpos($lower, mb_strtolower($word)) !== false) {
                return true;
            }
        }

        foreach ($anchors['numbers'] as $number) {
            if (str_contains($text, $number)) {
                return true;
            }
        }

        return false;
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
