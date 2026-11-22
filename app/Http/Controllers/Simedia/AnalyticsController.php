<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountRowResource;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\Schedule;
use App\Services\Analytics\PublicationInsightRefresher;
use App\Services\Cache\SimediaCache;
use App\Services\Logging\JobLogRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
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

        $userId = $request->user()->id;
        $lock = Cache::lock("simedia:refresh-insights:{$userId}", 120);

        if (! $lock->get()) {
            return response()->json(['message' => 'An insights refresh is already running.'], 429);
        }

        try {
            $data = $recorder->recordSync($userId, 'Refresh analytics insights', 'Insights', fn () => $refresher->refresh($request->user()));
            $cache->forgetAnalytics($userId);

            return response()->json(['data' => $data]);
        } finally {
            $lock->release();
        }
    }

    public function index(Request $request, SimediaCache $cache): Response
    {
        $userId = $request->user()->id;

        $contents = Content::query()
            ->where('user_id', $userId)
            ->where(function ($query): void {
                $query->where('status', 'Published')
                    ->orWhereNotNull('draft_ready_at');
            })
            ->with(['versions', 'targets'])
            ->orderByDesc('created_at')
            ->get();

        $publications = Schedule::query()
            ->where('user_id', $userId)
            ->with(['latestAttempt'])
            ->orderByDesc('created_at')
            ->get();

        $accounts = InstagramAccount::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();

        $today = now('Asia/Makassar');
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
            'accountRows' => AccountRowResource::collection($accounts)->resolve(),
            'metrics' => $analytics['metrics'],
            'series' => $analytics['series'],
            'lastDay' => $lastDay,
        ]);
    }
}
