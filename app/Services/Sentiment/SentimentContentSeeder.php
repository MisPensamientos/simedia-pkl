<?php

namespace App\Services\Sentiment;

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\Stance;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns one selected Instagram post into a real Content draft for one stance.
 *
 * Only the seed is written here. The AI text version, the selected version, and the slide images
 * come from the same endpoints the Create flow uses, so this module never grows a second generator.
 * The slot stores the content id, not a copy of its text: edits in Create stay visible and deleting
 * the draft clears the slot through the foreign key.
 */
class SentimentContentSeeder
{
    public function seed(
        SentimentPost $post,
        Stance $stance,
        InstagramAccount $account,
        int $userId,
        ?int $slides = null,
    ): Content {
        return DB::transaction(function () use ($post, $stance, $account, $userId, $slides): Content {
            $slot = "{$stance->value}_content_id";
            $existing = $post->{$slot};
            $requestedSlides = $slides;

            if ($existing !== null) {
                $content = Content::query()->where('user_id', $userId)->find($existing);

                if ($content instanceof Content && $content->status !== ContentStatus::Published) {
                    if ($requestedSlides === null || $this->slideCount($content) === $requestedSlides) {
                        $this->reassignAccount($content, $account);
                        $post->forceFill(["{$stance->value}_written_at" => now()])->save();

                        return $content->refresh()->load(['versions', 'targets']);
                    }
                }
            }

            $slides = max(1, min(5, $slides ?? (int) $post->slide_count));
            $cover = $post->image_urls[0] ?? null;
            $videoUrl = is_string($post->video_url) && trim($post->video_url) !== ''
                ? trim($post->video_url)
                : null;
            $hasVideo = $videoUrl !== null;
            $primaryMedia = $videoUrl ?? $cover;
            $type = $slides > 1
                ? ContentType::Carousel
                : ($hasVideo ? ContentType::Reels : ContentType::SingleImage);
            $aspect = $type === ContentType::Reels ? ContentAspect::Reels : ContentAspect::Portrait;
            $slideMediaTypes = $hasVideo
                ? ['video', ...array_fill(0, max(0, $slides - 1), 'image')]
                : null;
            $slideCovers = $hasVideo && $cover !== null
                ? [$cover, ...array_fill(0, max(0, $slides - 1), null)]
                : null;
            $headline = $this->headline($post->caption ?? '');
            $title = $headline;
            $supporting = $post->caption;
            $handle = $account->displayHandle();

            $ownerHandle = ltrim(trim((string) ($post->owner_username ?? '')), '@');
            $newsSource = $ownerHandle !== '' ? '@'.$ownerHandle : null;

            $content = new Content;
            $content->forceFill([
                'user_id' => $userId,
                'title' => $title,
                'content_type' => $type,
                'aspect' => $aspect,
                'status' => ContentStatus::Draft,
                'media_url' => $primaryMedia,
                'news_source' => $newsSource,
                'news_url' => $post->short_code ? 'https://www.instagram.com/p/'.$post->short_code.'/' : null,
                'text_style' => null,
                'image_style' => null,
            ])->save();

            $version = $content->versions()->create([
                'label' => 'Versi User #1',
                'source' => VersionSource::User,
                'headline' => $headline,
                'caption' => $post->caption ?? $headline,
                'hashtags' => $post->hashtags ?? [],
                'supporting_text' => $supporting,
                'cover_category' => '',
                'cover_handle' => $handle,
                'slide_headlines' => array_fill(0, $slides, ''),
                'slide_bodies' => array_fill(0, $slides, ''),
                'slide_media_urls' => $this->slideMedia($primaryMedia, $slides),
                'slide_media_types' => $slideMediaTypes,
                'slide_covers' => $slideCovers,
                'user_edited' => true,
            ]);

            $content->targets()->create([
                'instagram_account_id' => $account->id,
                'template_id' => $account->template_id,
                'media_urls' => $primaryMedia === null ? [] : [$primaryMedia],
                'rendered_media_urls' => [],
            ]);

            $content->forceFill(['selected_version_id' => $version->id])->save();
            $post->forceFill([$slot => $content->id, "{$stance->value}_written_at" => now()])->save();

            return $content->load(['versions', 'targets']);
        });
    }

    private function reassignAccount(Content $content, InstagramAccount $account): void
    {
        $target = $content->targets()->first();

        if ($target !== null) {
            if ($target->instagram_account_id !== $account->id || $target->template_id !== $account->template_id) {
                $target->forceFill([
                    'instagram_account_id' => $account->id,
                    'template_id' => $account->template_id,
                    'rendered_media_urls' => [],
                ])->save();
            }
        } else {
            $content->targets()->create([
                'instagram_account_id' => $account->id,
                'template_id' => $account->template_id,
                'media_urls' => $content->media_url === null ? [] : [$content->media_url],
                'rendered_media_urls' => [],
            ]);
        }

        $version = $content->versions()->whereKey($content->selected_version_id)->first()
            ?? $content->versions()->first();

        if ($version !== null && $version->cover_handle !== $account->displayHandle()) {
            $version->forceFill(['cover_handle' => $account->displayHandle()])->save();
        }
    }

    private function slideCount(Content $content): int
    {
        $version = $content->versions->firstWhere('id', $content->selected_version_id)
            ?? $content->versions->first();

        return max(1, count($version?->slide_bodies ?? []));
    }

    /**
     * @return list<string>
     */
    private function slideMedia(?string $cover, int $slides): array
    {
        $media = array_fill(0, $slides, '');

        if ($cover !== null) {
            $media[0] = $cover;
        }

        return $media;
    }

    private function headline(string $caption): string
    {
        $first = trim(preg_split('/[.!?\n]/u', trim($caption))[0] ?? '');

        if ($first === '') {
            $first = trim($caption);
        }

        return Str::limit($first !== '' ? $first : 'Untitled draft', 120);
    }
}
