<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Logging\JobLogRecorder;
use App\Services\Search\SerperReferenceSearcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Searches relevant news articles and social media posts by keyword via Serper.dev.
 */
class ReferenceSearchController extends Controller
{
    public function search(
        Request $request,
        SerperReferenceSearcher $searcher,
        JobLogRecorder $recorder,
    ): JsonResponse {
        $validated = $request->validate([
            'keyword' => ['required', 'string', 'min:2', 'max:100'],
            'platform' => ['sometimes', 'string', Rule::in(SerperReferenceSearcher::PLATFORMS)],
        ]);

        $keyword = trim((string) $validated['keyword']);
        $platform = (string) ($validated['platform'] ?? 'articles');

        try {
            $result = $recorder->recordSync(
                $request->user()->id,
                'Search references',
                "{$platform}: {$keyword}",
                fn (): array => $searcher->search($keyword, $platform),
            );
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json([
            'data' => $result['items'],
            'meta' => [
                'keyword' => $keyword,
                'platform' => $platform,
                'cached' => $result['cached'],
                'total' => count($result['items']),
            ],
        ]);
    }
}
