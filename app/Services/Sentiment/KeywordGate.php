<?php

namespace App\Services\Sentiment;

/**
 * Does the post itself talk about the keyword?
 *
 * Only the caption is read. A hashtag is not evidence: posts tag the province to buy reach while
 * their content is about something else entirely, and a post whose only tie to the keyword is
 * `#kalteng` is not a post about Kalteng. The account name is not evidence either — who wrote the
 * post says nothing about what it says.
 *
 * The match must land on a whole word, so "kaltengnesia" does not match "kalteng". A multi-word
 * keyword matches any run of whitespace between its words, so "banjir besar" also finds "banjir
 *  besar" and "banjir\nbesar".
 */
final class KeywordGate
{
    public function matches(string $keyword, ?string $caption): bool
    {
        $needle = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $keyword)));

        if ($needle === '') {
            return false;
        }

        $haystack = mb_strtolower(trim($caption ?? ''));

        if ($haystack === '') {
            return false;
        }

        $words = array_map(static fn (string $word): string => preg_quote($word, '/'), explode(' ', $needle));
        $pattern = '/(?<![\p{L}\p{N}])'.implode('\s+', $words).'(?![\p{L}\p{N}])/u';

        return preg_match($pattern, $haystack) === 1;
    }
}
