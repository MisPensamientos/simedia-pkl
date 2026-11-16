<?php

namespace App\Services\Sentiment;

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\Stance;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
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
        ?NewsItem $article = null,
    ): Content {
        return DB::transaction(function () use ($post, $stance, $account, $userId, $article): Content {
            $slot = "{$stance->value}_content_id";
            $existing = $post->{$slot};

            if ($existing !== null) {
                $content = Content::query()->where('user_id', $userId)->find($existing);

                if ($content instanceof Content) {
                    if ($article instanceof NewsItem) {
                        // Keep the operator's title and text; only the attribution follows the
                        // reference the next generation was told to use.
                        $content->forceFill([
                            'news_source' => $article->source,
                            'news_url' => $article->url,
                        ])->save();
                    }

                    return $content->load(['versions', 'targets']);
                }
            }

            $slides = max(1, min(5, (int) $post->slide_count));
            $type = $slides > 1 ? ContentType::Carousel : ContentType::SingleImage;
            $cover = $post->image_urls[0] ?? null;
            $headline = $this->headline($post->caption ?? '');
            $title = $article instanceof NewsItem ? $article->title : $headline;
            $supporting = $article instanceof NewsItem ? $article->summary : $post->caption;
            $handle = $account->displayHandle();

            $content = new Content;
            $content->forceFill([
                'user_id' => $userId,
                'title' => $title,
                'content_type' => $type,
                'aspect' => ContentAspect::Portrait,
                'status' => ContentStatus::Draft,
                'media_url' => $cover,
                'news_source' => $article?->source,
                'news_url' => $article?->url,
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
                'slide_media_urls' => $this->slideMedia($cover, $slides),
                'user_edited' => true,
            ]);

            $content->targets()->create([
                'instagram_account_id' => $account->id,
                'template_id' => $account->template_id,
                'media_urls' => $cover === null ? [] : [$cover],
                'rendered_media_urls' => [],
            ]);

            $content->forceFill(['selected_version_id' => $version->id])->save();
            $post->forceFill([$slot => $content->id, "{$stance->value}_written_at" => now()])->save();

            return $content->load(['versions', 'targets']);
        });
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
