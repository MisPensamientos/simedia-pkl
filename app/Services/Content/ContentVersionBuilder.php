<?php

namespace App\Services\Content;

use App\Enums\VersionSource;

/**
 * Builds the `content_versions` payload from validated draft save input, restoring empty slide
 * slots that Laravel's `ConvertEmptyStringsToNull` middleware converted to null.
 */
final class ContentVersionBuilder
{
    /** @var list<string> */
    private const OPTIONAL_ELEMENTS = [
        'supporting_text',
        'cover_category',
        'show_category',
        'cover_handle',
        'photo_credit',
        'show_source',
        'slide_show_source',
        'slide_sources',
        'credit_in_caption',
        'slide_headlines',
        'slide_bodies',
        'slide_media_urls',
        'slide_framings',
        'slide_media_types',
        'slide_clips',
        'slide_audio',
        'slide_covers',
        'slide_cover_selected',
        'slide_template_overlays',
        'slide_template_enabled',
        'slide_hidden_slots',
    ];

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function fromValidated(array $validated, string $label = 'Versi User #1'): array
    {
        $payload = [
            'label' => $label,
            'source' => VersionSource::User,
            'headline' => $validated['headline'],
            'caption' => $validated['caption'],
            'hashtags' => $validated['hashtags'],
            'user_edited' => true,
        ];

        foreach (self::OPTIONAL_ELEMENTS as $element) {
            if (! array_key_exists($element, $validated)) {
                continue;
            }

            $payload[$element] = $element === 'slide_hidden_slots' && is_array($validated[$element])
                ? array_map(
                    static fn (mixed $slots): array => is_array($slots) ? array_values($slots) : [],
                    $validated[$element],
                )
                : $this->normalizeEmptySlots($validated[$element]);
        }

        return $payload;
    }

    private function normalizeEmptySlots(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return array_map(
            static fn (mixed $slot): mixed => $slot === null ? '' : $slot,
            $value,
        );
    }
}
