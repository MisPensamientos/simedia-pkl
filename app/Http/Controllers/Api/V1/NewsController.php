<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NewsScope;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NewsItemResource;
use App\Models\NewsItem;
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
}
