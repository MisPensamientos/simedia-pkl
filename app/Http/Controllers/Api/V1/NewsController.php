<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NewsScope;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NewsItemResource;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Services\News\NewsRefresher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
     * Pull the publisher feeds now, for the editions the caller can publish from.
     *
     * There is no schedule: the picker's refresh button is the only trigger, so the work happens
     * when an operator asks for it and never behind their back. The national edition is always
     * included, and the local editions are the caller's own provinces — one operator's refresh must
     * not fetch another operator's desk.
     */
    public function refresh(Request $request, NewsRefresher $refresher): JsonResponse
    {
        $provinces = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('location')
            ->where('location', '<>', '')
            ->distinct()
            ->pluck('location')
            ->map(fn ($location): string => (string) $location)
            ->values()
            ->all();

        $result = $refresher->refresh(provinces: $provinces);

        return response()->json([
            'data' => [
                'stored' => $result['stored'],
                'editions' => $result['lines'],
                'warnings' => $result['warnings'],
            ],
        ]);
    }
}
