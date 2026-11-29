<?php

namespace App\Listeners;

use App\Enums\ContentStatus;
use App\Enums\VersionSource;
use App\Events\BatchSiblingContentUpdated;
use App\Models\Content;
use App\Models\ContentBatchItem;
use Illuminate\Support\Facades\DB;

/**
 * Propagates copy and media edits from one batch draft to all other draft accounts in the same
 * batch that share the same source story, preserving each account's handle and template.
 */
class SyncBatchSiblingContents
{
    public function handle(BatchSiblingContentUpdated $event): void
    {
        $source = $event->sourceContent;
        $version = $event->sourceVersion;

        if ($source->batch_id === null) {
            return;
        }

        $sourceItem = ContentBatchItem::query()
            ->where('content_batch_id', $source->batch_id)
            ->where('content_id', $source->id)
            ->first();

        $siblingContentIds = null;

        if ($sourceItem instanceof ContentBatchItem) {
            $itemQuery = ContentBatchItem::query()
                ->where('content_batch_id', $source->batch_id)
                ->whereNotNull('content_id')
                ->where('content_id', '!=', $source->id);

            if (is_string($sourceItem->reference_url) && trim($sourceItem->reference_url) !== '') {
                $itemQuery->where('reference_url', $sourceItem->reference_url);
            } elseif (is_string($sourceItem->reference_label) && trim($sourceItem->reference_label) !== '') {
                $itemQuery->where('reference_label', $sourceItem->reference_label);
            }

            $siblingContentIds = $itemQuery->pluck('content_id')->all();
        }

        $query = Content::query()
            ->with(['selectedVersion', 'targets'])
            ->where('user_id', $source->user_id)
            ->where('batch_id', $source->batch_id)
            ->where('id', '!=', $source->id)
            ->where('status', ContentStatus::Draft);

        if ($siblingContentIds !== null) {
            if ($siblingContentIds === []) {
                return;
            }

            $query->whereIn('id', $siblingContentIds);
        } elseif (is_string($source->news_url) && trim($source->news_url) !== '') {
            $query->where('news_url', $source->news_url);
        }

        $siblings = $query->get();

        if ($siblings->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($siblings, $source, $version): void {
            foreach ($siblings as $sibling) {
                $existingHandle = $sibling->selectedVersion?->cover_handle;

                $sibling->forceFill([
                    'title' => $source->title,
                    'content_type' => $source->content_type,
                    'aspect' => $source->aspect,
                    'media_url' => $source->media_url,
                    'news_source' => $source->news_source,
                    'news_url' => $source->news_url,
                    'text_style' => $source->text_style,
                    'image_style' => $source->image_style,
                    'draft_ready_at' => null,
                ])->save();

                $nextUserCount = $sibling->versions()->where('source', VersionSource::User)->count() + 1;

                $newVersion = $sibling->versions()->create([
                    'label' => 'Versi User #'.$nextUserCount,
                    'source' => VersionSource::User,
                    'headline' => $version->headline,
                    'caption' => $version->caption,
                    'hashtags' => $version->hashtags,
                    'supporting_text' => $version->supporting_text,
                    'cover_category' => $version->cover_category,
                    'show_category' => (bool) ($version->show_category ?? true),
                    'cover_handle' => $existingHandle ?? $version->cover_handle,
                    'photo_credit' => $version->photo_credit,
                    'show_source' => (bool) ($version->show_source ?? false),
                    'slide_show_source' => $version->slide_show_source,
                    'slide_sources' => $version->slide_sources,
                    'credit_in_caption' => (bool) ($version->credit_in_caption ?? false),
                    'slide_headlines' => $version->slide_headlines,
                    'slide_bodies' => $version->slide_bodies,
                    'slide_visual_briefs' => $version->slide_visual_briefs,
                    'slide_media_urls' => $version->slide_media_urls,
                    'slide_framings' => $version->slide_framings,
                    'slide_media_types' => $version->slide_media_types,
                    'slide_clips' => $version->slide_clips,
                    'slide_audio' => $version->slide_audio,
                    'slide_covers' => $version->slide_covers,
                    'slide_cover_selected' => $version->slide_cover_selected,
                    'slide_template_enabled' => $version->slide_template_enabled,
                    'slide_hidden_slots' => $version->slide_hidden_slots,
                    'user_edited' => true,
                ]);

                $sibling->forceFill(['selected_version_id' => $newVersion->id])->save();

                foreach ($sibling->targets as $target) {
                    $target->forceFill([
                        'media_urls' => $version->slide_media_urls ?: ($source->media_url ? [$source->media_url] : []),
                        'rendered_media_urls' => [],
                        'rendered_fingerprint' => null,
                        'rendered_video_url' => null,
                        'rendered_video_fingerprint' => null,
                    ])->save();
                }
            }
        });

        $event->syncedCount = $siblings->count();
    }
}
