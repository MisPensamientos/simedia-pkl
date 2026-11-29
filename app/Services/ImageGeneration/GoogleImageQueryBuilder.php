<?php

namespace App\Services\ImageGeneration;

use App\Models\Content;
use App\Models\ContentVersion;
use Illuminate\Support\Str;

/**
 * Builds a concise, context-aware Google Images query for one slide.
 *
 * Combines the core story subject with the slide's own headline or body so each carousel slide
 * searches for a relevant yet distinct visual rather than repeating the exact same phrase.
 */
final class GoogleImageQueryBuilder
{
    private const MAX_LENGTH = 120;

    /** @var list<string> */
    private const STOP_WORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'dengan', 'pada', 'ini', 'itu',
        'dalam', 'atau', 'oleh', 'akan', 'telah', 'sudah', 'bisa', 'dapat', 'juga',
        'the', 'and', 'for', 'with', 'from', 'that', 'this', 'into', 'about',
    ];

    /**
     * Builds one story-level query shared across all slides of a carousel so Serper `/images` is
     * called only once per batch (cached 60 min), while Vision picks the best distinct photo per
     * slide using each slide's own context.
     */
    public function buildStoryQuery(Content $content, ContentVersion $version): string
    {
        $topic = $this->clean($content->title) ?: $this->clean($version->headline);
        $words = $this->keywords($topic, 5);

        if ($words === []) {
            $fallback = $this->clean($version->supporting_text) ?: $this->clean($version->caption);
            $words = $this->keywords($fallback, 5);
        }

        $query = trim(implode(' ', $words));

        if ($query === '') {
            return 'berita indonesia';
        }

        return Str::limit($query, self::MAX_LENGTH, '');
    }

    public function build(Content $content, ContentVersion $version, int $slideIndex): string
    {
        $topic = $this->clean($content->title) ?: $this->clean($version->headline);
        $slideHeadline = $this->clean($version->slide_headlines[$slideIndex] ?? null);
        $slideBody = $this->clean($version->slide_bodies[$slideIndex] ?? null);

        $focusWords = $this->keywords(trim($slideHeadline.' '.$slideBody), 5);
        $topicWords = $this->keywords($topic, 3);

        // Slide-specific keywords come first so each slide searches its own subject; top up with
        // story-level keywords only when the slide has few concrete words.
        $sourceWords = count($focusWords) >= 3
            ? $focusWords
            : [...$focusWords, ...$topicWords];

        $merged = [];
        $seen = [];

        foreach ($sourceWords as $word) {
            $key = mb_strtolower($word);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $merged[] = $word;

            if (count($merged) >= 5) {
                break;
            }
        }

        if ($merged === []) {
            $fallback = $this->clean($version->supporting_text) ?: $this->clean($version->caption);
            $merged = $this->keywords($fallback, 5);
        }

        $query = trim(implode(' ', $merged));

        if ($query === '') {
            return 'berita indonesia';
        }

        return Str::limit($query, self::MAX_LENGTH, '');
    }

    private function clean(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $cleaned = preg_replace('/#\S+/u', ' ', $value) ?? $value;
        $cleaned = preg_replace('/[^\p{L}\p{N}\s-]+/u', ' ', $cleaned) ?? $cleaned;

        return trim((string) preg_replace('/\s+/u', ' ', $cleaned));
    }

    /**
     * @return list<string>
     */
    private function keywords(string $text, int $limit): array
    {
        if ($text === '') {
            return [];
        }

        $tokens = preg_split('/\s+/u', $text) ?: [];
        $result = [];

        foreach ($tokens as $token) {
            $token = trim($token, '-');
            if (mb_strlen($token) < 2) {
                continue;
            }

            if (in_array(mb_strtolower($token), self::STOP_WORDS, true)) {
                continue;
            }

            $result[] = $token;

            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }
}
