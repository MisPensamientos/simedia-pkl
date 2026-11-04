<?php

namespace App\Services\ImageGeneration;

use App\Enums\ContentStatus;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Models\ImageGeneration;
use App\Models\ImageGenerationBatch;
use Illuminate\Support\Facades\DB;

/**
 * Writes one finished image into the version the batch was built from.
 *
 * Written per image rather than at the end of the batch, so a picture that exists stays even if the
 * tab is closed or the next slide has to wait for quota. An image never overwrites media the
 * operator already picked.
 */
final class ImageDraftWriter
{
    /** New images fill the frame, centred, with no zoom. */
    private const DEFAULT_FRAMING = [
        'fit' => 'cover',
        'x' => 50,
        'y' => 50,
        'zoom' => 1,
    ];

    public function apply(ImageGenerationBatch $batch, ImageGeneration $generation): bool
    {
        $url = $generation->output['url'] ?? null;

        if (! is_string($url) || $url === '') {
            return false;
        }

        return DB::transaction(function () use ($batch, $generation, $url): bool {
            /** @var Content|null $content */
            $content = Content::query()->lockForUpdate()->find($batch->content_id);

            if (! $content instanceof Content || $content->status !== ContentStatus::Draft) {
                return false;
            }

            if ($content->selected_version_id !== $batch->version_id) {
                return false;
            }

            /** @var ContentVersion|null $version */
            $version = ContentVersion::query()
                ->where('content_id', $content->id)
                ->find($batch->version_id);

            if (! $version instanceof ContentVersion) {
                return false;
            }

            $urls = is_array($version->slide_media_urls) ? $version->slide_media_urls : [];
            $index = (int) $generation->slide_index;
            $count = max(
                count($urls),
                count($version->slide_bodies ?? []),
                count($version->slide_headlines ?? []),
                $index + 1,
            );

            $urls = array_pad($urls, $count, null);
            $framings = is_array($version->slide_framings) ? array_values($version->slide_framings) : [];
            $framings = array_pad($framings, $count, null);
            $framings[$index] = is_array($framings[$index] ?? null)
                ? $framings[$index]
                : self::DEFAULT_FRAMING;

            // Never replace media the operator chose or a news photo.
            if (is_string($urls[$index] ?? null) && $urls[$index] !== '') {
                return true;
            }

            $urls[$index] = $url;
            $version->forceFill([
                'slide_media_urls' => array_values($urls),
                'slide_framings' => array_values($framings),
            ])->save();
            $content->touch();

            return true;
        });
    }
}
