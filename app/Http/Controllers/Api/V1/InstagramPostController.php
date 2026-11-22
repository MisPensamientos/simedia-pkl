<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\RefreshInstagramPostsJob;
use App\Models\InstagramAccount;
use App\Services\Instagram\PostRefresher;
use App\Services\Logging\JobLogRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Refreshing the reference posts the picker offers.
 *
 * There is no schedule: the picker's refresh button and the console command are the only triggers,
 * so the Apify spend happens when an operator asks for it. The provinces are always the caller's
 * own, taken from their accounts — one operator's refresh never fetches another's province.
 */
class InstagramPostController extends Controller
{
    public function refresh(Request $request, PostRefresher $refresher, JobLogRecorder $recorder): JsonResponse
    {
        // One province plus parallel pictures fits the web limit; the old all-provinces request
        // could not. The ceiling stays as a guard for a slow Apify run.
        @set_time_limit(120);

        $validated = $request->validate([
            'location' => ['nullable', 'string', 'max:255'],
            'async' => ['sometimes', 'boolean'],
        ]);

        $requested = trim((string) ($validated['location'] ?? ''));
        $provinces = $this->provincesFor($request);

        if ($requested !== '') {
            $provinces = array_values(array_filter(
                $provinces,
                static fn (string $province): bool => $province === $requested,
            ));

            if ($provinces === []) {
                throw ValidationException::withMessages([
                    'location' => 'That province is not set on one of your Instagram accounts.',
                ]);
            }
        }

        if ($provinces === []) {
            throw ValidationException::withMessages([
                'location' => 'Set a province on an Instagram account before refreshing posts.',
            ]);
        }

        // Apify bills per search, so a second press inside the freshness window answers from what is
        // already stored. `force` is the operator saying the data is stale anyway.
        $force = $request->boolean('force');

        if ($request->boolean('async') && $requested !== '') {
            $key = RefreshInstagramPostsJob::statusKey($request->user()->id, $requested);
            $status = Cache::get($key);

            if (is_array($status) && in_array($status['status'] ?? null, ['queued', 'running'], true)) {
                return response()->json([
                    'data' => [
                        'queued' => true,
                        'location' => $requested,
                        'status_url' => $this->statusUrl($requested),
                    ],
                ], 202);
            }

            Cache::put($key, ['status' => 'queued', 'stored' => 0, 'warning' => null], 3600);

            RefreshInstagramPostsJob::dispatch($request->user()->id, $requested, $force);

            return response()->json([
                'data' => [
                    'queued' => true,
                    'location' => $requested,
                    'status_url' => $this->statusUrl($requested),
                ],
            ], 202);
        }

        [$stored, $warnings] = $recorder->recordSync(
            $request->user()->id,
            'Refresh Instagram references',
            implode(', ', $provinces),
            function () use ($provinces, $refresher, $force): array {
                $stored = 0;
                $warnings = [];

                foreach ($provinces as $province) {
                    $result = $refresher->refresh($province, $force);
                    $stored += $result['stored'];

                    if ($result['warning'] !== null) {
                        $warnings[] = $result['warning'];
                    }
                }

                return [$stored, $warnings];
            },
        );

        return response()->json([
            'data' => ['stored' => $stored, 'provinces' => $provinces, 'warnings' => $warnings],
        ], 201);
    }

    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['required', 'string', 'max:255'],
        ]);

        $location = trim((string) $validated['location']);

        if (! in_array($location, $this->provincesFor($request), true)) {
            throw ValidationException::withMessages([
                'location' => 'That province is not set on one of your Instagram accounts.',
            ]);
        }

        $status = Cache::get(RefreshInstagramPostsJob::statusKey($request->user()->id, $location), [
            'status' => 'idle',
            'stored' => 0,
            'warning' => null,
        ]);

        return response()->json([
            'data' => [
                'location' => $location,
                'status' => $status['status'] ?? 'idle',
                'stored' => $status['stored'] ?? 0,
                'warning' => $status['warning'] ?? null,
                'status_url' => $this->statusUrl($location),
            ],
        ]);
    }

    private function statusUrl(string $location): string
    {
        return url('/api/v1/instagram-posts/refresh/status?location='.rawurlencode($location));
    }

    /**
     * @return list<string>
     */
    private function provincesFor(Request $request): array
    {
        return InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('location')
            ->where('location', '<>', '')
            ->distinct()
            ->orderBy('location')
            ->pluck('location')
            ->map(static fn ($location): string => (string) $location)
            ->values()
            ->all();
    }
}
