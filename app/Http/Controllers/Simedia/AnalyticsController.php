<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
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
 * collections the other pages do, plus metrics as one row per published post. `lastDay` is the
 * server's idea of "today" in WITA; the charts anchor their windows to it instead of a constant.
 */
class AnalyticsController extends Controller
{
    public function refresh(Request $request, PublicationInsightRefresher $refresher, JobLogRecorder $recorder, SimediaCache $cache): JsonResponse
    {
        // Manual only: the page's button calls this, and no schedule or page load spends a provider call.
        @set_time_limit(120);

        $validated = $request->validate([
            'account_id' => ['nullable', 'integer'],
        ]);

        $userId = $request->user()->id;
        $accountId = isset($validated['account_id']) ? (int) $validated['account_id'] : null;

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
        $lock = Cache::lock($lockKey, 120);

        if (! $lock->get()) {
            return response()->json(['message' => 'An insights refresh is already running.'], 429);
        }

        try {
            $data = $recorder->recordSync(
                $userId,
                'Refresh analytics insights',
                'Insights',
                fn () => $refresher->refresh($request->user(), $accountId),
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

            return ['metrics' => $metrics, 'series' => $series];
        });

        return Inertia::render('analytics', [
            'contents' => ContentResource::collection($contents)->resolve(),
            'publications' => PublicationResource::collection($publications)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            'metrics' => $analytics['metrics'],
            'series' => $analytics['series'],
            'lastDay' => $lastDay,
        ]);
    }
}
