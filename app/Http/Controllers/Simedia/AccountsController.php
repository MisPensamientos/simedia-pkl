<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountRowResource;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\InstagramAccountMedia;
use App\Models\PostMetric;
use App\Models\Schedule;
use App\Services\Cache\SimediaCache;
use App\Services\Templates\DefaultTemplateSeeder;
use App\Support\AppTimezone;
use App\Support\Provinces;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Accounts page and per-account detail & analytics page.
 *
 * Templates travel from the server because they are editable database rows now; the client catalogue
 * is only a compatibility fallback for old drafts.
 *
 * Provinces do travel from the server: the setup wizard's picker and the API's validation rule must
 * offer exactly the same list, and `config/regions.php` is where it lives.
 */
class AccountsController extends Controller
{
    public function index(Request $request, DefaultTemplateSeeder $seeder, SimediaCache $cache): Response
    {
        $seeder->ensureSeededFor($request->user());

        $accounts = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('id')
            ->get();

        return Inertia::render('accounts', [
            'accounts' => AccountRowResource::collection($accounts)->resolve(),
            'provinces' => Provinces::all(),
            'customTemplates' => $cache->templates($request->user()->id),
        ]);
    }

    /**
     * Detail and analytics for a single connected or disconnected account, including both
     * simedia-published posts and organic posts synced directly from Instagram.
     */
    public function show(
        Request $request,
        InstagramAccount $instagramAccount,
        DefaultTemplateSeeder $seeder,
        SimediaCache $cache,
    ): Response {
        $userId = $request->user()->id;

        abort_unless($instagramAccount->user_id === $userId, 404);

        $seeder->ensureSeededFor($request->user());

        $accountId = $instagramAccount->id;

        $contents = Content::query()
            ->where('user_id', $userId)
            ->where(function ($builder): void {
                $builder->where('status', 'Published')
                    ->orWhereNotNull('draft_ready_at');
            })
            ->where(function ($builder) use ($accountId): void {
                $builder->whereHas('targets', fn ($query) => $query->where('instagram_account_id', $accountId))
                    ->orWhereHas('schedules', fn ($query) => $query->where('instagram_account_id', $accountId));
            })
            ->with(['versions', 'targets'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $publications = Schedule::query()
            ->where('user_id', $userId)
            ->where('instagram_account_id', $accountId)
            ->with(['latestAttempt'])
            ->orderByDesc('created_at')
            ->get();

        $today = AppTimezone::now();
        $lastDay = $today->toDateString();

        $days = [];
        for ($offset = 89; $offset >= 0; $offset--) {
            $days[] = $today->copy()->subDays($offset)->toDateString();
        }

        $daySet = array_flip($days);

        $metrics = PostMetric::query()
            ->where('user_id', $userId)
            ->where('instagram_account_id', $accountId)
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
            ->where('instagram_account_id', $accountId)
            ->whereBetween('date', [$days[0], $lastDay])
            ->selectRaw('date, sum(likes) as likes, sum(comments) as comments, sum(views) as views')
            ->groupBy('date')
            ->get();

        /** @var array<string, array{likes: int, comments: int, views: int}> $byDay */
        $byDay = [];
        foreach ($daily as $row) {
            $day = $row->date instanceof \DateTimeInterface
                ? $row->date->format('Y-m-d')
                : (string) $row->date;

            $byDay[$day] = [
                'likes' => (int) $row->likes,
                'comments' => (int) $row->comments,
                'views' => (int) $row->views,
            ];
        }

        $externalRows = InstagramAccountMedia::query()
            ->where('user_id', $userId)
            ->where('instagram_account_id', $accountId)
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
                    $current = $byDay[$day] ?? ['likes' => 0, 'comments' => 0, 'views' => 0];
                    $byDay[$day] = [
                        'likes' => $current['likes'] + (int) $item->likes,
                        'comments' => $current['comments'] + (int) $item->comments,
                        'views' => $current['views'] + (int) $item->views,
                    ];
                }
            }
        }

        $series = [];
        foreach ($days as $day) {
            $reading = $byDay[$day] ?? ['likes' => 0, 'comments' => 0, 'views' => 0];
            $series[] = ['date' => $day, ...$reading];
        }

        return Inertia::render('account-detail', [
            'account' => AccountRowResource::make($instagramAccount)->resolve(),
            'instagramAccount' => InstagramAccountResource::make($instagramAccount)->resolve(),
            'accountStats' => [
                'followers_count' => $instagramAccount->followers_count,
                'follows_count' => $instagramAccount->follows_count,
                'media_count' => $instagramAccount->media_count,
                'insights_synced_at' => $instagramAccount->insights_synced_at?->toIso8601String(),
                'insights_summary' => $instagramAccount->insights_summary,
            ],
            'provinces' => Provinces::all(),
            'customTemplates' => $cache->templates($userId),
            'contents' => ContentResource::collection($contents)->resolve(),
            'publications' => PublicationResource::collection($publications)->resolve(),
            'metrics' => $metrics,
            'series' => $series,
            'externalMedia' => $externalMedia,
            'lastDay' => $lastDay,
        ]);
    }
}
