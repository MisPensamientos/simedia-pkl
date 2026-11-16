<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\NewsItemResource;
use App\Http\Resources\Api\V1\SentimentPostResource;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Models\SentimentPost;
use App\Services\Sentiment\NewsSentimentClassifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The Sentiment page.
 *
 * Every row belongs to the signed-in operator, because every verdict was paid for by their search.
 * The keyword chosen is remembered through the query string so a refreshed page stays on the same
 * keyword; without one, the most recent keyword is shown.
 */
class SentimentController extends Controller
{
    /** How many ranked posts one keyword sends to the page. */
    private const POSTS = 10;

    public function index(Request $request): Response
    {
        @set_time_limit(30);

        $userId = (int) $request->user()->id;

        $keywords = SentimentPost::query()
            ->where('user_id', $userId)
            ->whereNotNull('rank')
            ->distinct()
            ->orderBy('keyword')
            ->pluck('keyword')
            ->map(static fn ($keyword): string => (string) $keyword)
            ->values()
            ->all();

        $asked = $request->query('keyword');
        $selected = is_string($asked) && $asked !== ''
            ? mb_strtolower(trim($asked))
            : ($keywords[0] ?? null);

        $posts = $selected === null
            ? collect()
            : SentimentPost::query()
                ->where('user_id', $userId)
                ->where('keyword', $selected)
                ->with([
                    'contraContent.versions', 'contraContent.targets',
                    'proContent.versions', 'proContent.targets',
                ])
                ->whereNotNull('rank')
                ->orderBy('rank')
                ->limit(self::POSTS)
                ->get();

        $news = $selected === null
            ? collect()
            : NewsItem::query()
                ->where(function ($query) use ($selected): void {
                    $like = '%'.mb_strtolower($selected).'%';
                    $query->whereRaw('lower(title) like ?', [$like])
                        ->orWhereRaw('lower(summary) like ?', [$like]);
                })
                ->where('published_at', '>=', now()->subDays(30))
                ->orderByDesc('published_at')
                ->limit(8)
                ->get();

        $pending = $news->filter(static fn (NewsItem $article): bool => $article->sentiment === null);

        if ($pending->isNotEmpty()) {
            try {
                $verdicts = app(NewsSentimentClassifier::class)->classify($pending->map(
                    static fn (NewsItem $article): array => [
                        'id' => (int) $article->id,
                        'title' => $article->title,
                        'summary' => $article->summary,
                        'source' => $article->source,
                    ],
                )->values()->all());

                foreach ($pending as $article) {
                    $verdict = $verdicts[(int) $article->id] ?? null;

                    if ($verdict === null) {
                        continue;
                    }

                    $article->forceFill([
                        'sentiment' => $verdict['sentiment'],
                        'sentiment_reason' => $verdict['reason'],
                        'sentiment_at' => now(),
                    ])->save();
                }
            } catch (Throwable $exception) {
                // A classifier outage must not hide the articles; they simply stay Unrated.
                Log::warning('News sentiment classification failed.', ['message' => $exception->getMessage()]);
            }
        }

        $accounts = InstagramAccount::query()
            ->where('user_id', $userId)
            ->where('status', 'connected')
            ->whereNull('superseded_at')
            ->orderBy('id')
            ->get();

        return Inertia::render('sentiment', [
            'keywords' => $keywords,
            'selectedKeyword' => $selected,
            'posts' => SentimentPostResource::collection($posts)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            'news' => NewsItemResource::collection($news)->resolve(),
        ]);
    }
}
