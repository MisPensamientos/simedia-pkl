<?php

namespace App\Services\Instagram;

use App\Support\Provinces;

/**
 * What a province means as an Instagram search.
 *
 * The place list already lives in `config/regions.php` for the news editions, so the same words
 * drive the hashtag searches and the local gate; there is no second list to keep in step. Hashtags
 * are the first three keywords with their spaces removed, because Instagram tags carry no spaces:
 * "banda aceh" is searched as `#bandaaceh`.
 */
final class PostSearchTerms
{
    /**
     * @return list<string>
     */
    public static function keywords(string $province): array
    {
        return Provinces::keywordsFor($province);
    }

    /**
     * Every hashtag the province can be searched by, in catalogue order.
     *
     * The refresher spends them a few rounds at a time, so the order is the priority: the province
     * name first, then its places. `$from` and `$take` pick a slice for one round.
     *
     * @return list<string>
     */
    public static function hashtags(string $province, int $from = 0, ?int $take = null): array
    {
        $tags = [];

        foreach (self::keywords($province) as $keyword) {
            // Any run of whitespace, not just one space, and lower-case like every other tag: the
            // catalogue's keywords are lower-case, and a gap would produce a URL the actor cannot open.
            $tag = '#'.mb_strtolower((string) preg_replace('/\s+/u', '', $keyword));

            if (! in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }
        }

        return $take === null ? $tags : array_slice($tags, $from, $take);
    }

    /**
     * Does the post actually name the province or a place inside it?
     *
     * The search by hashtag reaches posts that merely used the tag, so the caption and the post's
     * own hashtags are checked before anything is classified.
     *
     * @param  list<string>  $hashtags
     */
    public static function matches(string $province, ?string $caption, array $hashtags): bool
    {
        $haystack = mb_strtolower(trim(($caption ?? '').' '.implode(' ', $hashtags)));

        if ($haystack === '') {
            return false;
        }

        foreach (self::keywords($province) as $keyword) {
            if ($keyword !== '' && str_contains($haystack, mb_strtolower($keyword))) {
                return true;
            }
        }

        return false;
    }
}
