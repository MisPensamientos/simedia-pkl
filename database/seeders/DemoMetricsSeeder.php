<?php

namespace Database\Seeders;

use App\Models\PostMetric;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Performance history for the demo account's published posts.
 *
 * Ninety days of rows per published post, shaped so a chart has a wave to draw and a 7-day window
 * has something to sum. This replaces what `mock/analytics.ts` generated in the browser.
 */
class DemoMetricsSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@simedia.test')->first();

        if ($user === null) {
            return;
        }

        $schedules = Schedule::query()
            ->where('user_id', $user->id)
            ->with('content')
            ->get();

        foreach ($schedules as $index => $schedule) {
            $seed = $index + 1;

            for ($dayOffset = 89; $dayOffset >= 0; $dayOffset--) {
                $date = now('Asia/Makassar')->subDays($dayOffset)->toDateString();
                $wave = 0.5 + 0.5 * sin(($dayOffset + $seed * 3) / 3.1);

                $metric = PostMetric::query()->firstOrNew([
                    'content_id' => $schedule->content_id,
                    'date' => $date,
                ]);

                // `forceFill`: `user_id` is not fillable, and this seeder must also work when it is
                // run directly rather than through the seed command's `Model::unguarded()` wrapper.
                $metric->forceFill([
                    'user_id' => $user->id,
                    'instagram_account_id' => $schedule->instagram_account_id,
                    'likes' => (int) round(60 + 180 * $wave * (1 + ($seed % 3) * 0.4)),
                    'comments' => (int) round(6 + 18 * $wave),
                    'views' => (int) round(1_400 + 6_000 * $wave * (1 + ($seed % 4) * 0.3)),
                ])->save();
            }
        }
    }
}
