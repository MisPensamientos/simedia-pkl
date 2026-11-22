<?php

namespace App\Services\Content;

/**
 * The stock phrases the prompts forbid, and the check that keeps them out.
 *
 * Prompt rules alone did not hold: at temperature 0.7 the model still wrote "seluruh tuntutan" and
 * "di tengah tekanan publik" while the same phrases sat in `VOICE_RULES`. The list lives here as
 * data so the prompt and the check can be verified against each other.
 */
final class BannedPhrases
{
    /** @return list<string> */
    public static function all(): array
    {
        return [
            'di tengah',
            'tak hanya',
            'bukan hanya',
            'menjadi bukti',
            'patut diapresiasi',
            'perlu diketahui',
            'sebagai informasi',
            'kabar baiknya',
            'sorotan',
            'dapat dipastikan',
            'menuai sorotan',
            'menunjukkan',
            'mencerminkan',
            'menegaskan komitmen',
            'berbagai aspirasi',
            'seluruh tuntutan',
        ];
    }

    /**
     * @param  array<string, string|array<int, string>|null>  $fields  Field label => text or list of texts.
     * @return list<string>
     */
    public function violations(array $fields): array
    {
        $hits = [];

        foreach ($fields as $label => $value) {
            foreach ((array) $value as $text) {
                if (! is_string($text) || trim($text) === '') {
                    continue;
                }

                foreach (self::all() as $phrase) {
                    $pattern = '/(?<![\p{L}])'.preg_quote($phrase, '/').'(?![\p{L}])/iu';

                    if (preg_match($pattern, $text) === 1) {
                        $hits[$label.'|'.$phrase] = 'The '.str_replace('_', ' ', $label).' uses the stock phrase "'.$phrase.'".';
                    }
                }
            }
        }

        return array_values($hits);
    }
}
