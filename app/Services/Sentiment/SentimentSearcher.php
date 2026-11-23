<?php

namespace App\Services\Sentiment;

use App\Models\SentimentPost;
use App\Models\User;
use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Instagram\PostImageStore;
use App\Services\Instagram\PostNormalizer;
use App\Services\Instagram\PostVideoStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One keyword search: actor, caption gate, news gate, ranking, verdicts, and the top ten rows.
 *
 * The rows are not a cache. A verdict costs a model call and a draft costs another, so a re-search
 * updates facts and the current ranking while leaving `sentiment*` and both Content links exactly
 * as they were. A failed classifier throws before anything is written; a failed scrape is a
 * warning, because a provider outage is not a bug in the operator's keyword.
 */
class SentimentSearcher
{
    /** How many posts one keyword search asks the actor for. */
    public const LIMIT = 30;

    /** How many ranked posts the page keeps. */
    public const VISIBLE = 10;

    /** Older posts are not news for this search. */
    public const NEWS_DAYS = 30;

    public function __construct(
        private readonly ApifyInstagramClient $client,
        private readonly PostNormalizer $normalizer,
        private readonly PostImageStore $images,
        private readonly KeywordGate $gate,
        private readonly NewsGate $news,
        private readonly SentimentClassifier $classifier,
        private readonly ?PostVideoStore $videos = null,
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
            $this->normalizer->normalize($items, includeVideo: true),
            fn (array $post): bool => $this->gate->matches($keyword, $post['caption'] ?? null),
        ));

        if ($candidates === []) {
            return $this->failed("{$keyword}: no recent news post mentions the keyword.");
        }

        $cutoff = now()->subDays(self::NEWS_DAYS);
        $recent = array_values(array_filter(
            $candidates,
            static fn (array $post): bool => is_string($post['published_at'] ?? null)
                && CarbonImmutable::parse($post['published_at'])->greaterThanOrEqualTo($cutoff),
        ));

        if ($recent === []) {
            return $this->failed("{$keyword}: no recent news post mentions the keyword.");
        }

        /** @var array<string, SentimentPost> $existing */
        $existing = SentimentPost::query()
            ->where('user_id', $user->id)
            ->where('keyword', $keyword)
            ->whereIn('short_code', array_column($recent, 'short_code'))
            ->get()
            ->keyBy('short_code');

        // Existing rows already passed the news gate when they were stored. Only new candidates
        // pay for a news verdict, so a re-search of the same results costs nothing here.
        $fresh = array_values(array_filter(
            $recent,
            static fn (array $post): bool => ! $existing->has($post['short_code']),
        ));
        $kept = $fresh === [] ? [] : array_flip($this->news->keep($fresh));

        $news = array_values(array_filter(
            $recent,
            static fn (array $post): bool => $existing->has($post['short_code'])
                || isset($kept[$post['short_code']]),
        ));

        if ($news === []) {
            return $this->failed("{$keyword}: no recent news post mentions the keyword.");
        }

        usort($news, static function (array $left, array $right): int {
            $score = self::score($right) <=> self::score($left);

            if ($score !== 0) {
                return $score;
            }

            return CarbonImmutable::parse($right['published_at'])->getTimestamp()
                <=> CarbonImmutable::parse($left['published_at'])->getTimestamp();
        });

        $top = array_slice($news, 0, self::VISIBLE);
        $topCodes = array_column($top, 'short_code');

        // A verdict costs a model call, so only the selected posts without one are judged.
        $unjudged = array_values(array_filter(
            $top,
            static fn (array $post): bool => ! $existing->has($post['short_code']),
        ));

        $verdicts = $unjudged === [] ? [] : $this->classifier->classify($unjudged);

        // Only new rows pay for an image download: the ones already stored were re-hosted once.
        // Download them in one pool; ten sequential fetches are what push a search past 30 seconds.
        $downloads = $unjudged === []
            ? []
            : $this->images->downloadMany(array_map(
                static fn (array $post): array => $post['image_urls'] ?? [],
                $unjudged,
            ));
        $images = [];

        foreach ($unjudged as $index => $post) {
            $images[$post['short_code']] = $downloads[$index] ?? [];
        }

        $videoSources = [];
        foreach ($top as $index => $post) {
            $code = $post['short_code'];
            $storedRow = $existing->get($code);

            if ($storedRow instanceof SentimentPost && is_string($storedRow->video_url) && $storedRow->video_url !== '') {
                continue;
            }

            $sourceVideo = $post['video_url'] ?? null;
            if (is_string($sourceVideo) && $sourceVideo !== '') {
                $videoSources[$index] = $sourceVideo;
            }
        }

        $downloadedVideos = $videoSources === []
            ? []
            : ($this->videos ?? app(PostVideoStore::class))->downloadMany($videoSources);
        $videos = [];
        foreach ($downloadedVideos as $index => $storedUrl) {
            $videos[$top[$index]['short_code']] = $storedUrl;
        }

        DB::transaction(function () use ($user, $keyword, $top, $verdicts, $existing, $images, $videos, $topCodes): void {
            foreach ($top as $position => $post) {
                $code = $post['short_code'];
                $rank = $position + 1;
                $score = self::score($post);
                $facts = [
                    'owner_username' => $post['owner_username'],
                    'caption' => $post['caption'],
                    'hashtags' => $post['hashtags'],
                    'likes' => $post['likes'],
                    'comments' => $post['comments'],
                    'type' => $post['type'],
                    'slide_count' => $post['slide_count'],
                    'aspect' => $post['aspect'] ?? null,
                    'published_at' => $post['published_at'],
                    'synced_at' => now(),
                    'rank' => $rank,
                    'score' => $score,
                    'ranked_at' => now(),
                ];

                if (isset($videos[$code])) {
                    $facts['video_url'] = $videos[$code];
                }

                $stored = $existing->get($code);

                if ($stored instanceof SentimentPost) {
                    // The verdict and both content links are paid output; never rewritten here.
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
                    'video_url' => $videos[$code] ?? null,
                    'sentiment' => $verdicts[$code]['sentiment'],
                    'sentiment_reason' => $verdicts[$code]['reason'],
                    'sentiment_at' => now(),
                ]);
            }

            $stale = SentimentPost::query()
                ->where('user_id', $user->id)
                ->where('keyword', $keyword)
                ->whereNotIn('short_code', $topCodes)
                ->get();

            foreach ($stale as $row) {
                if ($row->contra_content_id === null && $row->pro_content_id === null) {
                    $row->delete();

                    continue;
                }

                // A generated draft is not search output; keep it reachable in Content, but drop it
                // from the current ranked board.
                $row->forceFill(['rank' => null, 'ranked_at' => null])->save();
            }
        });

        $stored = count($top);
        $warning = $stored < self::VISIBLE
            ? "{$keyword}: only {$stored} ".($stored === 1 ? 'recent news post was' : 'recent news posts were').' found.'
            : null;

        return ['stored' => $stored, 'found' => count($news), 'warning' => $warning];
    }

    /**
     * Public engagement, with comments weighted as the more deliberate signal.
     *
     * @param  array<string, mixed>  $post
     */
    public static function score(array $post): int
    {
        return max(0, (int) ($post['likes'] ?? 0))
            + 2 * max(0, (int) ($post['comments'] ?? 0));
    }

    /**
     * @return array{stored: 0, found: 0, warning: string}
     */
    private function failed(string $warning): array
    {
        return ['stored' => 0, 'found' => 0, 'warning' => $warning];
    }
}
