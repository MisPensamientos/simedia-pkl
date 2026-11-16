<?php

namespace App\Services\Sentiment;

use App\Models\SentimentPost;
use App\Models\User;
use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Instagram\PostImageStore;
use App\Services\Instagram\PostNormalizer;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One keyword search, from the actor to the stored verdicts.
 *
 * The rows are not a cache. A verdict costs a model call and a draft costs another, so a re-search
 * updates the post's facts — likes, comments, caption, images — and leaves `sentiment*`, `contra`
 * and `pro` exactly as they were. A failed classification throws before anything is written, so a
 * half-judged keyword never lands; a failed scrape is a warning, because a provider outage is not a
 * bug in the operator's keyword.
 */
class SentimentSearcher
{
    /** How many posts one keyword search asks the actor for. */
    public const LIMIT = 30;

    public function __construct(
        private readonly ApifyInstagramClient $client,
        private readonly PostNormalizer $normalizer,
        private readonly PostImageStore $images,
        private readonly KeywordGate $gate,
        private readonly SentimentClassifier $classifier,
    ) {}

    /**
     * @return array{stored: int, found: int, warning: ?string}
     */
    public function search(User $user, string $keyword): array
    {
        $keyword = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $keyword)));

        if ($keyword === '') {
            return $this->failed('Enter a keyword first.');
        }

        try {
            $items = $this->client->searchPosts($keyword, self::LIMIT);
        } catch (Throwable $exception) {
            return $this->failed(trim($exception->getMessage()));
        }

        // The caption is the only evidence: a post that merely carries the keyword's hashtag is
        // about something else, and sending it to the model would spend a call on the wrong subject.
        $candidates = array_values(array_filter(
            $this->normalizer->normalize($items),
            fn (array $post): bool => $this->gate->matches($keyword, $post['caption'] ?? null),
        ));

        if ($candidates === []) {
            return $this->failed("{$keyword}: no post mentions the keyword.");
        }

        /** @var array<string, SentimentPost> $existing */
        $existing = SentimentPost::query()
            ->where('user_id', $user->id)
            ->where('keyword', $keyword)
            ->whereIn('short_code', array_column($candidates, 'short_code'))
            ->get()
            ->keyBy('short_code');

        // A verdict costs a model call, so only posts without one are judged. A re-search that finds
        // nothing new calls the model zero times.
        $unjudged = array_values(array_filter(
            $candidates,
            static fn (array $post): bool => ! $existing->has($post['short_code']),
        ));

        $verdicts = $unjudged === [] ? [] : $this->classifier->classify($unjudged);

        // Only new rows pay for an image download: the ones already stored were re-hosted once.
        $images = [];

        foreach ($unjudged as $post) {
            $code = $post['short_code'];
            $images[$code] = $this->images->download($post['image_urls'] ?? []);
        }

        DB::transaction(function () use ($user, $keyword, $candidates, $verdicts, $existing, $images): void {
            foreach ($candidates as $post) {
                $code = $post['short_code'];
                $facts = [
                    'owner_username' => $post['owner_username'],
                    'caption' => $post['caption'],
                    'hashtags' => $post['hashtags'],
                    'likes' => $post['likes'],
                    'comments' => $post['comments'],
                    'type' => $post['type'],
                    'slide_count' => $post['slide_count'],
                    'published_at' => $post['published_at'],
                    'synced_at' => now(),
                ];

                $stored = $existing->get($code);

                if ($stored instanceof SentimentPost) {
                    // The verdict and both drafts are the operator's paid output; never rewritten here.
                    $stored->forceFill($facts)->save();

                    continue;
                }

                SentimentPost::query()->create([
                    ...$facts,
                    'user_id' => $user->id,
                    'keyword' => $keyword,
                    'short_code' => $code,
                    'url' => 'https://www.instagram.com/p/'.$code.'/',
                    'image_urls' => $images[$code] ?? [],
                    'sentiment' => $verdicts[$code]['sentiment'],
                    'sentiment_reason' => $verdicts[$code]['reason'],
                    'sentiment_at' => now(),
                ]);
            }
        });

        $stored = count($candidates);
        $warning = $stored < self::LIMIT
            ? "{$keyword}: only {$stored} ".($stored === 1 ? 'post was' : 'posts were').' found.'
            : null;

        return ['stored' => $stored, 'found' => $stored, 'warning' => $warning];
    }

    /**
     * @return array{stored: 0, found: 0, warning: string}
     */
    private function failed(string $warning): array
    {
        return ['stored' => 0, 'found' => 0, 'warning' => $warning];
    }
}
