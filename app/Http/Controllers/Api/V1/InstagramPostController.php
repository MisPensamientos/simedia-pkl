<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InstagramAccount;
use App\Services\Instagram\PostRefresher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
    public function refresh(Request $request, PostRefresher $refresher): JsonResponse
    {
        // One province plus parallel pictures fits the web limit; the old all-provinces request
        // could not. The ceiling stays as a guard for a slow Apify run.
        @set_time_limit(120);

        $validated = $request->validate([
            'location' => ['nullable', 'string', 'max:255'],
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

        $stored = 0;
        $warnings = [];

        foreach ($provinces as $province) {
            $result = $refresher->refresh($province, $force);
            $stored += $result['stored'];

            if ($result['warning'] !== null) {
                $warnings[] = $result['warning'];
            }
        }

        return response()->json([
            'data' => ['stored' => $stored, 'provinces' => $provinces, 'warnings' => $warnings],
        ], 201);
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
