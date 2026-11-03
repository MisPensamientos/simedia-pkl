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
    public function index(Request $request): Response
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

        // One daily series per account plus the combined one, keyed the way the page looks them up:
        // the account id the publication carries, and `all` for no account chosen. Days with no
        // rows are absent rather than zero-filled; the chart already indexes by date.
        $daily = PostMetric::query()
            ->where('user_id', $userId)
            ->selectRaw('instagram_account_id, date, sum(likes) as likes, sum(comments) as comments, sum(views) as views')
            ->groupBy('instagram_account_id', 'date')
            ->orderBy('date')
            ->get();

        $series = [];

        foreach ($daily as $row) {
            $day = $row->date instanceof \DateTimeInterface
                ? $row->date->format('Y-m-d')
                : (string) $row->date;
            $point = [
                'date' => $day,
                'likes' => (int) $row->likes,
                'comments' => (int) $row->comments,
                'views' => (int) $row->views,
            ];
            $key = (string) $row->instagram_account_id;

            $series[$key][$day] = $point;
            $series['all'][$day] ??= ['date' => $day, 'likes' => 0, 'comments' => 0, 'views' => 0];
            $series['all'][$day]['likes'] += $point['likes'];
            $series['all'][$day]['comments'] += $point['comments'];
            $series['all'][$day]['views'] += $point['views'];
        }

        // ksort inside each series so `slice(-days)` really means the most recent days.
        foreach ($series as $key => $days) {
            ksort($days);
            $series[$key] = array_values($days);
        }

        return Inertia::render('analytics', [
            'contents' => ContentResource::collection($contents)->resolve(),
            'publications' => PublicationResource::collection($publications)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            'accountRows' => AccountRowResource::collection($accounts)->resolve(),
            'metrics' => $metrics,
            'series' => $series,
            'lastDay' => now('Asia/Makassar')->toDateString(),
        ]);
    }
}
