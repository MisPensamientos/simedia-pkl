<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Models\InstagramAccount;
use App\Models\InstagramAccountMedia;
use App\Models\PostMetric;
use App\Services\Analytics\AccountInstagramSyncService;
use App\Services\Analytics\PublicationInsightRefresher;
use App\Services\Cache\SimediaCache;
use App\Services\Content\UserWorkspaceQuery;
use App\Services\Logging\JobLogRecorder;
use App\Support\AppTimezone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Analytics page.
 *
 * The page already composes its grid and series in the browser, so it receives the same four
 * collections the other pages do, plus metrics as one row per published post and synced organic
 * Instagram posts (`externalMedia`) published outside simedia.
 */
class AnalyticsController extends Controller
{
    public function refresh(
        Request $request,
        PublicationInsightRefresher $refresher,
        AccountInstagramSyncService $instagramSync,
        JobLogRecorder $recorder,
        SimediaCache $cache,
    ): JsonResponse {
        // Manual only: the page's button calls this, and no schedule or page load spends a provider call.
        @set_time_limit(180);

        $validated = $request->validate([
            'account_id' => ['nullable', 'integer'],
            'include_instagram' => ['sometimes', 'boolean'],
        ]);

        $userId = $request->user()->id;
        $accountId = isset($validated['account_id']) ? (int) $validated['account_id'] : null;
        $includeInstagram = (bool) ($validated['include_instagram'] ?? false);

        if ($accountId !== null) {
            $owned = InstagramAccount::query()
                ->where('user_id', $userId)
                ->where('id', $accountId)
                ->exists();

            abort_unless($owned, 404);
        }

        $lockKey = $accountId !== null
            ? "simedia:refresh-insights:{$userId}:{$accountId}"
            : "simedia:refresh-insights:{$userId}";
        $lock = Cache::lock($lockKey, 180);

        if (! $lock->get()) {
            return response()->json(['message' => 'An insights refresh is already running.'], 429);
        }

        try {
            $data = $recorder->recordSync(
                $userId,
                $includeInstagram ? 'Sync Instagram account & post insights' : 'Refresh analytics insights',
                'Insights',
                function () use ($request, $refresher, $instagramSync, $accountId, $includeInstagram): array {
                    $result = $refresher->refresh($request->user(), $accountId);

                    if (! $includeInstagram) {
                        return $result;
                    }

                    $synced = $instagramSync->sync($request->user(), $accountId);

                    return [
                        'refreshed' => $result['refreshed'],
                        'skipped' => $result['skipped'] + $synced['skipped'],
                        'cooldown' => $result['cooldown'] + $synced['cooldown'],
                        'warnings' => [...$result['warnings'], ...$synced['warnings']],
                        'accounts_synced' => $synced['accounts_synced'],
                        'media_synced' => $synced['media_synced'],
                    ];
                },
            );
            $cache->forgetAnalytics($userId);

            return response()->json(['data' => $data]);
        } finally {
            $lock->release();
        }
    }

    public function index(Request $request, SimediaCache $cache, UserWorkspaceQuery $workspace): Response
    {
        $userId = $request->user()->id;

        $contents = $workspace->contents($userId, readyOrPublishedOnly: true);
        $publications = $workspace->publications($userId);
        $accounts = $workspace->accounts($userId);

        $today = AppTimezone::now();
        $lastDay = $today->toDateString();
        $analytics = Cache::remember($cache->analyticsKey($userId, $lastDay), now()->addMinutes(5), function () use ($userId, $lastDay, $today): array {
            $days = [];

            for ($offset = 89; $offset >= 0; $offset--) {
                $days[] = $today->copy()->subDays($offset)->toDateString();
            }

            $daySet = array_flip($days);

            $metrics = PostMetric::query()
                ->where('user_id', $userId)
                ->selectRaw('content_id, sum(likes) as likes, sum(comments) as comments, sum(views) as views')
                ->groupBy('content_id')
                ->get()
                ->map(fn (PostMetric $row): array => [
                    'content_id' => (int) $row->content_id,
                    'likes' => (int) $row->likes,
                    'comments' => (int) $row->comments,
                    'views' => (int) $row->views,
                ])
                ->all();

            $daily = PostMetric::query()
                ->where('user_id', $userId)
                ->whereBetween('date', [$days[0], $lastDay])
                ->selectRaw('instagram_account_id, date, sum(likes) as likes, sum(comments) as comments, sum(views) as views')
                ->groupBy('instagram_account_id', 'date')
                ->get();

            /** @var array<string, array<string, array{likes: int, comments: int, views: int}>> $byAccount */
            $byAccount = [];

            foreach ($daily as $row) {
                $day = $row->date instanceof \DateTimeInterface
                    ? $row->date->format('Y-m-d')
                    : (string) $row->date;
                $key = (string) $row->instagram_account_id;

                $byAccount[$key][$day] = [
                    'likes' => (int) $row->likes,
                    'comments' => (int) $row->comments,
                    'views' => (int) $row->views,
                ];
            }

            $externalRows = InstagramAccountMedia::query()
                ->where('user_id', $userId)
                ->whereNull('content_id')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->get();

            $externalMedia = [];

            foreach ($externalRows as $item) {
                $externalMedia[] = [
                    'id' => $item->id,
                    'account_id' => (string) $item->instagram_account_id,
                    'external_media_id' => $item->external_media_id,
                    'media_type' => $item->media_type,
                    'media_product_type' => $item->media_product_type,
                    'caption' => $item->caption,
                    'media_url' => $item->media_url,
                    'thumbnail_url' => $item->thumbnail_url,
                    'permalink' => $item->permalink,
                    'published_at' => $item->published_at?->toIso8601String(),
                    'views' => (int) $item->views,
                    'reach' => (int) $item->reach,
                    'likes' => (int) $item->likes,
                    'comments' => (int) $item->comments,
                    'shares' => (int) $item->shares,
                    'saved' => (int) $item->saved,
                ];

                if ($item->published_at !== null) {
                    $day = $item->published_at->copy()->timezone(AppTimezone::name())->toDateString();

                    if (isset($daySet[$day])) {
                        $key = (string) $item->instagram_account_id;
                        $current = $byAccount[$key][$day] ?? ['likes' => 0, 'comments' => 0, 'views' => 0];
                        $byAccount[$key][$day] = [
                            'likes' => $current['likes'] + (int) $item->likes,
                            'comments' => $current['comments'] + (int) $item->comments,
                            'views' => $current['views'] + (int) $item->views,
                        ];
                    }
                }
            }

            $series = [];

            foreach ($byAccount as $key => $readings) {
                foreach ($days as $day) {
                    $reading = $readings[$day] ?? ['likes' => 0, 'comments' => 0, 'views' => 0];

                    $series[$key][] = ['date' => $day, ...$reading];
                }
            }

            foreach ($days as $index => $day) {
                $total = ['likes' => 0, 'comments' => 0, 'views' => 0];

                foreach ($byAccount as $readings) {
                    $reading = $readings[$day] ?? ['likes' => 0, 'comments' => 0, 'views' => 0];

                    $total['likes'] += $reading['likes'];
                    $total['comments'] += $reading['comments'];
                    $total['views'] += $reading['views'];
                }

                $series['all'][$index] = ['date' => $day, ...$total];
            }

            return ['metrics' => $metrics, 'series' => $series, 'externalMedia' => $externalMedia];
        });

        return Inertia::render('analytics', [
            'contents' => ContentResource::collection($contents)->resolve(),
            'publications' => PublicationResource::collection($publications)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            'metrics' => $analytics['metrics'],
            'series' => $analytics['series'],
            'externalMedia' => $analytics['externalMedia'] ?? [],
            'lastDay' => $lastDay,
        ]);
    }
}
