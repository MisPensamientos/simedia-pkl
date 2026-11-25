<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Logging\JobLogRecorder;
use App\Services\Media\MediaImporter;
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
    public function scrape(Request $request, MediaScrapeRouter $router, JobLogRecorder $recorder): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'starts_with:http://,https://', 'url', 'max:2048'],
        ]);

        $url = (string) $validated['url'];
        $result = $recorder->recordSync($request->user()->id, 'Scrape media URL', $url, fn () => $router->scrape($url));

        return response()->json([
            'data' => [
                'source_url' => $result['source_url'],
                'source_label' => $result['source_label'] ?? null,
                'driver' => $result['driver'],
                'items' => array_map(
                    static fn ($item): array => $item->toArray(),
                    $result['items'],
                ),
            ],
        ]);
    }

    public function import(Request $request, MediaImporter $importer, JobLogRecorder $recorder): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'starts_with:http://,https://', 'url', 'max:2048'],
            'source_url' => ['required', 'string', 'starts_with:http://,https://', 'url', 'max:2048'],
            'kind' => ['required', 'string', 'in:image,video'],
            'import_mode' => ['required', 'string', 'in:http,yt-dlp'],
        ]);

        $url = (string) $validated['url'];
        $data = $recorder->recordSync($request->user()->id, 'Import media URL', $url, fn () => $importer->import(
            $url,
            (string) $validated['source_url'],
            (string) $validated['kind'],
            (string) $validated['import_mode'],
        ));

        return response()->json(['data' => $data], 201);
    }
}
