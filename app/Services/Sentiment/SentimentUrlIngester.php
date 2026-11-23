<?php

namespace App\Services\Sentiment;

use App\Models\SentimentPost;
use App\Models\User;
use RuntimeException;

/**
 * One pasted URL becomes one row, keyed by the owner and the URL hash.
 *
 * A second scrape is a metadata refresh: the verdict and the two draft slots are paid output and
 * must not be rewritten by a later visit.
 */
class SentimentUrlIngester
{
    public function __construct(
        private readonly SentimentPostScraper $scraper,
        private readonly SentimentClassifier $classifier,
    ) {}

    /**
     * @return array{post: SentimentPost, existed: bool}
     */
    public function ingest(User $user, string $url): array
    {
        $data = $this->scraper->scrape($url);

        $existing = SentimentPost::query()
            ->where('user_id', $user->id)
            ->where('url_hash', $data->urlHash)
            ->first();

        $facts = [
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
        ];

        if ($existing instanceof SentimentPost) {
            $existing->forceFill($facts)->save();

            return ['post' => $existing->refresh(), 'existed' => true];
        }

        $verdicts = $this->classifier->classify([[
            'short_code' => $data->shortCode,
            'caption' => $data->caption,
        ]]);
        $verdict = $verdicts[$data->shortCode] ?? null;

        if ($verdict === null) {
            throw new RuntimeException('The classifier returned no verdict for this post.');
        }

        $post = SentimentPost::query()->create([
            ...$facts,
            'user_id' => $user->id,
            'url_hash' => $data->urlHash,
            'keyword' => null,
            'sentiment' => $verdict['sentiment'],
            'sentiment_reason' => $verdict['reason'],
            'sentiment_at' => now(),
        ]);

        return ['post' => $post, 'existed' => false];
    }
}
