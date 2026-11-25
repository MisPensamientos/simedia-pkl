<?php

namespace App\Services\Sentiment;

use App\Jobs\DownloadSentimentMediaJob;
use App\Models\SentimentPost;
use App\Models\User;

/**
 * One pasted URL becomes one row, keyed by the owner and the URL hash.
 *
 * Existing URLs return immediately without re-scraping, AI sentiment classification is skipped
 * (the operator chooses Pro or Contra directly), and cover/video mirroring runs asynchronously.
 */
class SentimentUrlIngester
{
    public function __construct(
        private readonly SentimentPostScraper $scraper,
    ) {}

    /**
     * @return array{post: SentimentPost, existed: bool}
     */
    public function ingest(User $user, string $url): array
    {
        $normalizedUrl = $this->scraper->normalizeUrl($url);
        $initialHash = $this->scraper->urlHashFor($normalizedUrl);

        $existing = SentimentPost::query()
            ->where('user_id', $user->id)
            ->where('url_hash', $initialHash)
            ->first();

        if ($existing instanceof SentimentPost) {
            return ['post' => $existing, 'existed' => true];
        }

        $data = $this->scraper->scrape($normalizedUrl, deferMedia: true);

        if ($data->urlHash !== $initialHash) {
            $existingByFinal = SentimentPost::query()
                ->where('user_id', $user->id)
                ->where('url_hash', $data->urlHash)
                ->first();

            if ($existingByFinal instanceof SentimentPost) {
                return ['post' => $existingByFinal, 'existed' => true];
            }
        }

        $post = SentimentPost::query()->create([
            'user_id' => $user->id,
            'url_hash' => $data->urlHash,
            'keyword' => null,
            'platform' => $data->platform,
            'url' => $data->url,
            'short_code' => $data->shortCode,
            'owner_username' => $data->author,
            'caption' => $data->caption,
            'hashtags' => $data->hashtags,
            'likes' => $data->likes,
            'comments' => $data->comments,
            'type' => $data->type,
            'slide_count' => $data->slideCount,
            'aspect' => $data->aspect,
            'image_urls' => $data->imageUrls,
            'video_url' => $data->videoUrl,
            'published_at' => $data->publishedAt,
            'synced_at' => now(),
            'sentiment' => null,
            'sentiment_reason' => null,
            'sentiment_at' => null,
        ]);

        if ($data->pendingCoverUrl !== null || $data->pendingVideoUrl !== null) {
            DownloadSentimentMediaJob::dispatch(
                sentimentPostId: $post->id,
                sourceUrl: $data->url,
                coverUrl: $data->pendingCoverUrl,
                videoUrl: $data->pendingVideoUrl,
                videoImportMode: $data->pendingVideoImportMode,
            );
        }

        return ['post' => $post->refresh(), 'existed' => false];
    }
}
