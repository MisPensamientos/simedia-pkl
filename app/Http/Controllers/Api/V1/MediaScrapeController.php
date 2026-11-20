<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Media\MediaScrapeRouter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Inspects a pasted URL before the operator chooses anything.
 *
 * Nothing is downloaded or stored here; the import endpoint does that after a selection. The URL
 * safety guard runs before the router touches the network, including every redirect hop.
 */
class MediaScrapeController extends Controller
{
    public function scrape(Request $request, MediaScrapeRouter $router): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'starts_with:http://,https://', 'url', 'max:2048'],
        ]);

        $result = $router->scrape((string) $validated['url']);

        return response()->json([
            'data' => [
                'source_url' => $result['source_url'],
                'driver' => $result['driver'],
                'items' => array_map(
                    static fn ($item): array => $item->toArray(),
                    $result['items'],
                ),
            ],
        ]);
    }
}
