<?php

namespace App\Services\Instagram;

use App\Models\InstagramPost;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Refreshes one province's reference posts.
 *
 * Each refresh spends at most one Apify search round (`ROUNDS = 1`), keeps posts that name a place
 * in the province, selects up to `KEEP` highest-engagement posts, and asks the classifier once on
 * the selected slice solely to stamp `usable` ("Good reference" vs "Not recommended").
 *
 * A round that learns nothing leaves the previous rows in place, and the result says so in
 * `warning`. Apify bills per search, not per result, so a province whose rows are still fresh is
 * answered from what is already stored. `$force` is the operator insisting: the picker's refresh
 * button and the console command can pass it once the caller knows the data is stale.
 */
class PostRefresher
{
    /** How many references the picker offers per province. */
    public const KEEP = 20;

    /** How many searches one province may spend per refresh. */
    public const ROUNDS = 1;

    /** How many hashtags one round searches. */
    public const TAGS_PER_ROUND = 3;

    /** How long a province's rows count as current, in hours. */
    public const FRESH_HOURS = 6;

    public function __construct(
        private readonly ApifyInstagramClient $client,
        private readonly PostNormalizer $normalizer,
        private readonly PostClassifier $classifier,
        private readonly PostImageStore $images,
        private readonly PostVideoStore $videos,
    ) {}

    /**
     * @return array{stored: int, warning: ?string}
     */
    public function refresh(string $province, bool $force = false): array
    {
        if (PostSearchTerms::keywords($province) === []) {
            return $this->failed("{$province} is not in the province catalogue.");
        }

        if (! $force) {
            $fresh = $this->freshlySynced($province);

            if ($fresh !== null) {
                return [
                    'stored' => $fresh,
                    'warning' => "{$province}: the rows are less than ".self::FRESH_HOURS.' hours old, so Apify was not called.',
                ];
            }
        }

        $pool = [];
        $warnings = [];
        $rounds = 0;

        for ($round = 0; $round < self::ROUNDS; $round++) {
            $hashtags = PostSearchTerms::hashtags($province, $round * self::TAGS_PER_ROUND, self::TAGS_PER_ROUND);

            if ($hashtags === []) {
                break;
            }

            $rounds++;

            try {
                $items = $this->client->fetchPosts($hashtags);
            } catch (Throwable $exception) {
                $warnings[] = trim($exception->getMessage());

                continue;
            }

            foreach ($this->normalizer->normalize($items, includeVideo: true, requireVideo: true) as $post) {
                $code = $post['short_code'];

                if (isset($pool[$code])) {
                    continue;
                }

                if (! PostSearchTerms::matches($province, $post['caption'] ?? null, $post['hashtags'] ?? [])) {
                    continue;
                }

                $pool[$code] = $post;
            }
        }

        if ($pool === []) {
            return $this->failed($warnings === []
                ? "{$province}: no post names a place in the province, previous rows kept."
                : "{$province}: ".implode('; ', array_unique($warnings)).', previous rows kept.');
        }

        // Select purely by engagement; the classifier only labels the selected rows as usable
        // ("Good reference") or not ("Not recommended") without dropping posts or spending rounds.
        $selected = array_slice($this->rank($pool), 0, self::KEEP);
        $accepted = [];

        try {
            foreach ($this->classifier->keep($selected) as $code) {
                $accepted[$code] = true;
            }
        } catch (Throwable $exception) {
            $warnings[] = 'the classifier failed ('.trim($exception->getMessage()).')';
        }
        $images = $this->images->downloadMany(array_map(
            static fn (array $post): array => $post['image_urls'],
            $selected,
        ));

        $videoUrls = [];

        foreach ($selected as $index => $post) {
            if ($post['type'] === 'Video' && is_string($post['video_url'] ?? null)) {
                $videoUrls[$index] = $post['video_url'];
            }
        }

        $videos = $this->videos->downloadMany($videoUrls);
        $rows = [];
        $droppedVideos = 0;

        foreach ($selected as $index => $post) {
            $videoUrl = $post['type'] === 'Video' ? ($videos[$index] ?? null) : null;

            // A Reels row without a local video is a dead player after the CDN URL expires.
            if ($post['type'] === 'Video' && $videoUrl === null) {
                $droppedVideos++;

                continue;
            }

            $rows[] = [
                'short_code' => $post['short_code'],
                'owner_username' => $post['owner_username'],
                'caption' => $post['caption'],
                'hashtags' => $post['hashtags'],
                'likes' => $post['likes'],
                'comments' => $post['comments'],
                'type' => $post['type'] === 'Video' ? 'Reels' : $post['type'],
                'slide_count' => $post['slide_count'],
                'image_urls' => $images[$index] ?? [],
                'video_url' => $videoUrl,
                'usable' => isset($accepted[$post['short_code']]),
                'published_at' => $post['published_at'],
                'synced_at' => now(),
            ];
        }

        DB::transaction(function () use ($province, $rows): void {
            InstagramPost::query()->where('location', $province)->delete();

            foreach ($rows as $row) {
                InstagramPost::query()->create(['location' => $province, ...$row]);
            }
        });

        $warning = null;

        if ($droppedVideos > 0) {
            $notice = "{$droppedVideos} Reels ".($droppedVideos === 1 ? 'video' : 'videos').' could not be rehosted and were skipped';
            $warnings[] = $notice;
        }

        if (count($rows) < self::KEEP) {
            $warning = "{$province}: only ".count($rows).' posts were found in '.$rounds.' '.($rounds === 1 ? 'round' : 'rounds').'.';
        }

        if ($warnings !== []) {
            $notice = implode('; ', array_unique($warnings));
            $warning = $warning === null ? "{$province}: {$notice}." : $warning.' '.$notice.'.';
        }

        return ['stored' => count($rows), 'warning' => $warning];
    }

    /**
     * How many rows this province already has, or null when they are stale enough to refetch.
     *
     * A province with no rows is never fresh: the first refresh is what the picker is waiting for,
     * and a cached empty answer would leave the operator looking at nothing.
     */
    private function freshlySynced(string $province): ?int
    {
        $query = InstagramPost::query()->where('location', $province);

        $count = $query->count();
        $lastSynced = (clone $query)->max('synced_at');

        if ($count === 0 || $lastSynced === null) {
            return null;
        }

        $syncedAt = $lastSynced instanceof \DateTimeInterface
            ? $lastSynced
            : new \DateTimeImmutable((string) $lastSynced);

        return $syncedAt > now()->subHours(self::FRESH_HOURS) ? $count : null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $posts
     * @return list<array<string, mixed>>
     */
    private function rank(array $posts): array
    {
        $posts = array_values($posts);

        usort($posts, static fn (array $a, array $b): int => [($b['likes'] + $b['comments']), $b['published_at']] <=> [($a['likes'] + $a['comments']), $a['published_at']]);

        return $posts;
    }

    /**
     * @return array{stored: 0, warning: string}
     */
    private function failed(string $warning): array
    {
        return ['stored' => 0, 'warning' => $warning];
    }
}
