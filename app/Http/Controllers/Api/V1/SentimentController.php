<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Stance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSentimentSearchRequest;
use App\Http\Requests\Api\V1\StoreSentimentUrlRequest;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\SentimentPostResource;
use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use App\Services\Logging\JobLogRecorder;
use App\Services\Sentiment\SentimentContentSeeder;
use App\Services\Sentiment\SentimentSearcher;
use App\Services\Sentiment\SentimentUrlIngester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * The two Sentiment mutations: searching a keyword, and writing one draft.
 *
 * Both reach a paid provider inside the request, so both are synchronous — the page needs the answer
 * to move on. A provider failure answers 503 with the provider's own sentence; the operator needs to
 * know whether to retry, and the row keeps whatever it already had.
 */
class SentimentController extends Controller
{
    public function store(StoreSentimentUrlRequest $request, SentimentUrlIngester $ingester, JobLogRecorder $recorder): JsonResponse
    {
        set_time_limit(120);

        try {
            $url = (string) $request->validated('url');
            $result = $recorder->recordSync($request->user()->id, 'Scrape sentiment post', $url, fn () => $ingester->ingest($request->user(), $url));
        } catch (RuntimeException $exception) {
            return $this->providerFailure($exception);
        }

        return response()->json([
            'data' => SentimentPostResource::make($result['post'])->resolve(),
        ], $result['existed'] ? 200 : 201);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $deleted = SentimentPost::query()
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['data' => ['deleted' => $deleted]]);
    }

    public function search(StoreSentimentSearchRequest $request, SentimentSearcher $searcher, JobLogRecorder $recorder): JsonResponse
    {
        // One search runs the actor, two model passes, and image downloads synchronously. The
        // default 30-second PHP limit is shorter than that work.
        set_time_limit(120);

        $keyword = (string) $request->validated('keyword');

        try {
            $result = $recorder->recordSync($request->user()->id, 'Search sentiment', $keyword, fn () => $searcher->search($request->user(), $keyword));
        } catch (RuntimeException $exception) {
            return $this->providerFailure($exception);
        }

        return response()->json([
            'data' => [
                'keyword' => mb_strtolower(trim($keyword)),
                'stored' => $result['stored'],
                'found' => $result['found'],
                'warning' => $result['warning'],
            ],
        ], 201);
    }

    public function createContent(
        Request $request,
        SentimentPost $sentimentPost,
        SentimentContentSeeder $seeder,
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

        $stance = Stance::from((string) $validated['stance']);
        $slot = "{$stance->value}_content_id";
        $existed = $sentimentPost->{$slot} !== null;
        $account = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail((int) $validated['account_id']);
        $content = $seeder->seed(
            $sentimentPost,
            $stance,
            $account,
            (int) $request->user()->id,
            isset($validated['slides']) ? (int) $validated['slides'] : null,
        );
        $sentimentPost->refresh()->load([
            'contraContent.versions', 'contraContent.targets',
            'proContent.versions', 'proContent.targets',
        ]);

        return response()->json([
            'data' => [
                'stance' => $stance->value,
                'content' => ContentResource::make($content)->resolve(),
                'sentiment' => SentimentPostResource::make($sentimentPost)->resolve(),
            ],
        ], $existed ? 200 : 201);
    }

    private function providerFailure(RuntimeException $exception): JsonResponse
    {
        return response()->json(['message' => $exception->getMessage()], 503);
    }
}
