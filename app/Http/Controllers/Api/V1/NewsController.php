<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NewsScope;
use App\Enums\Stance;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\NewsItemResource;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Services\Content\NewsArticleContentSeeder;
use App\Services\Logging\JobLogRecorder;
use App\Services\News\NewsKeywordSearcher;
use App\Services\News\NewsRefresher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\ValidationException;

/**
 * The scraped articles, filtered to one edition.
 *
 * Read-only: rows arrive from `news:refresh`, never from a request. The page usually receives the
 * same list as an Inertia prop; this endpoint exists so the picker can narrow by city without a
 * page reload.
 */
class NewsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['sometimes', 'string', Rule::enum(NewsScope::class)],
            'location_id' => ['sometimes', 'nullable', 'string', 'max:50'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $items = NewsItem::query()
            ->when(
                isset($validated['scope']),
                fn ($query) => $query->where('scope', $validated['scope'])
            )
            ->when(
                isset($validated['location_id']) && $validated['location_id'] !== null,
                fn ($query) => $query->where('location_id', $validated['location_id'])
            )
            ->orderByDesc('published_at')
            ->limit((int) ($validated['limit'] ?? 20))
            ->get();

        return response()->json([
            'data' => NewsItemResource::collection($items)->resolve(),
        ]);
    }

    /**
     * Search the publishers by keyword when the feed cache has no matching article.
     *
     * Results are written to `news_items` so the reference keeps a stable id and a later page load
     * sees the same article. The upstream scrape is cached for thirty minutes.
     */
    public function search(Request $request, NewsKeywordSearcher $searcher, JobLogRecorder $recorder): JsonResponse
    {
        @set_time_limit(90);

        $validated = $request->validate([
            'keyword' => ['required', 'string', 'min:2', 'max:60'],
        ]);

        $keyword = (string) $validated['keyword'];
        $result = $recorder->recordSync($request->user()->id, 'Search news articles', $keyword, fn () => $searcher->search($keyword));
        $items = [];

        foreach ($result['items'] as $article) {
            $published = Carbon::parse($article['publishedAt']);

            $item = NewsItem::query()->firstOrNew(['url' => $article['url']]);
            $item->fill([
                'source' => $article['source'],
                'title' => $article['title'],
                'summary' => $article['summary'],
                'image_url' => $article['imageUrl'],
                'published_at' => $published,
            ]);

            if (! $item->exists) {
                // A search result has no edition of its own; keep a row that already belonged to a
                // local edition, but a new one joins the national reference list.
                $item->forceFill([
                    'scope' => NewsScope::National,
                    'location_id' => null,
                    'category' => null,
                    'is_breaking' => false,
                ]);
            }

            $item->save();
            $items[] = $item;
        }

        return response()->json([
            'data' => NewsItemResource::collection($items)->resolve(),
            'warnings' => $result['warnings'],
        ]);
    }

    /**
     * Seed a Content draft from one article, for the Sentiment reference action.
     *
     * The article is already stored; the response lets the client run Create's generation
     * pipeline. No Sentiment row points at this draft because the article is the subject.
     */
    public function createContent(
        Request $request,
        NewsItem $newsItem,
        NewsArticleContentSeeder $seeder,
    ): JsonResponse {
        $validated = $request->validate([
            'stance' => ['required', 'string', Rule::in(['contra', 'pro'])],
            'slides' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'account_id' => [
                'required', 'integer',
                Rule::exists('instagram_accounts', 'id')->where(
                    fn ($query) => $query->where('user_id', $request->user()->id)
                        ->where('status', 'connected')
                        ->whereNull('superseded_at')
                ),
            ],
        ]);

        Stance::from((string) $validated['stance']);
        $account = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail((int) $validated['account_id']);
        $content = $seeder->seed(
            $newsItem,
            $account,
            (int) $request->user()->id,
            (int) ($validated['slides'] ?? 1),
        );

        return response()->json([
            'data' => ContentResource::make($content)->resolve(),
        ], 201);
    }

    /**
     * Pull the publisher feeds now, for the editions the caller can publish from.
     *
     * There is no schedule: the picker's refresh button is the only trigger, so the work happens
     * when an operator asks for it and never behind their back. The national edition is always
     * included, and the local editions are the caller's own provinces — one operator's refresh must
     * not fetch another operator's desk.
     */
    public function refresh(Request $request, NewsRefresher $refresher, JobLogRecorder $recorder): JsonResponse
    {
        // A province search reads several publishers and their article pages; the old 30-second
        // web limit cut the refresh before the rows were written.
        @set_time_limit(180);

        $validated = $request->validate([
            'location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'scope' => ['sometimes', 'string', Rule::in(['national', 'local'])],
        ]);

        $provinces = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('location')
            ->where('location', '<>', '')
            ->distinct()
            ->pluck('location')
            ->map(fn ($location): string => (string) $location)
            ->values()
            ->all();

        $requested = trim((string) ($validated['location'] ?? ''));
        $scope = $validated['scope'] ?? null;

        if ($requested !== '' && ! in_array($requested, $provinces, true)) {
            throw ValidationException::withMessages([
                'location' => 'That province is not set on one of your Instagram accounts.',
            ]);
        }

        $subject = $requested !== '' ? $requested : ($scope === 'national' ? 'National' : 'All editions');
        $result = $recorder->recordSync($request->user()->id, 'Refresh news articles', $subject, function () use ($scope, $requested, $provinces, $refresher): array {
            if ($scope === 'national') {
                return $refresher->refresh(only: 'national', provinces: $provinces);
            }

            if ($requested !== '') {
                return $refresher->refresh(only: 'loc-'.$requested, provinces: [$requested]);
            }

            return $refresher->refresh(provinces: $provinces);
        });

        return response()->json([
            'data' => [
                'stored' => $result['stored'],
                'created' => $result['created'],
                'editions' => $result['lines'],
                'warnings' => $result['warnings'],
            ],
        ]);
    }
}
