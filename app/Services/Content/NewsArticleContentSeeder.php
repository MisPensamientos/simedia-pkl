<?php

namespace App\Services\Content;

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use Illuminate\Support\Facades\DB;

/**
 * Seeds a real Content draft from one article, for the Sentiment article action.
 *
 * The article is already in `news_items`, so no copy is invented here: its title, summary, source,
 * URL and picture become the seed. The AI version is written by the same generation pipeline as
 * Create; this class only gives that pipeline a valid parent.
 */
class NewsArticleContentSeeder
{
    public function seed(NewsItem $article, InstagramAccount $account, int $userId, int $slides = 1): Content
    {
        return DB::transaction(function () use ($article, $account, $userId, $slides): Content {
            $slides = max(1, min(5, $slides));
            $type = $slides > 1 ? ContentType::Carousel : ContentType::SingleImage;
            $cover = $article->image_url !== null && str_starts_with($article->image_url, 'https://')
                ? $article->image_url
                : null;
            $handle = $account->displayHandle();

            $content = new Content;
            $content->forceFill([
                'user_id' => $userId,
                'title' => $article->title,
                'content_type' => $type,
                'aspect' => ContentAspect::Portrait,
                'status' => ContentStatus::Draft,
                'media_url' => $cover,
                'news_source' => $article->source,
                'news_url' => $article->url,
                'text_style' => null,
                'image_style' => null,
            ])->save();

            $version = $content->versions()->create([
                'label' => 'Versi User #1',
                'source' => VersionSource::User,
                'headline' => $article->title,
                'caption' => $article->summary !== '' ? $article->summary : $article->title,
                'hashtags' => [],
                'supporting_text' => $article->summary,
                'cover_category' => '',
                'cover_handle' => $handle,
                'slide_headlines' => array_fill(0, $slides, ''),
                'slide_bodies' => array_fill(0, $slides, ''),
                'slide_media_urls' => $cover === null ? array_fill(0, $slides, '') : [$cover, ...array_fill(0, max(0, $slides - 1), '')],
                'user_edited' => true,
            ]);

            $content->targets()->create([
                'instagram_account_id' => $account->id,
                'template_id' => $account->template_id,
                'media_urls' => $cover === null ? [] : [$cover],
                'rendered_media_urls' => [],
            ]);

            $content->forceFill(['selected_version_id' => $version->id])->save();

            return $content->load(['versions', 'targets']);
        });
    }
}
