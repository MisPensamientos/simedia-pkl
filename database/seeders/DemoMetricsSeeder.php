<?php

namespace Database\Seeders;

use App\Models\PostMetric;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Performance history for the demo account's published posts.
 *
 * One row per day from the day the post went out to today, shaped so a chart has a wave to draw
 * and a 7-day window has something to sum. A post with no `published_at` is read as ninety days
 * old, which is the whole window.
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
            // Dates, not moments: the column is a date, and a wall-clock timestamp read back in UTC
            // would shift the window by a day. The window is measured in WITA like every screen.
            $today = now('Asia/Makassar')->toDateString();
            $windowStart = Carbon::parse($today, 'Asia/Makassar')->subDays(89)->toDateString();

            // A metric cannot precede its post: the row starts on the day the post went out.
            $published = $schedule->published_at?->toDateString() ?? $windowStart;
            $firstDay = $published < $windowStart ? $windowStart : $published;

            for ($date = Carbon::parse($firstDay, 'Asia/Makassar'); $date->toDateString() <= $today; $date->addDay()) {
                $dayOffset = (int) Carbon::parse($today, 'Asia/Makassar')->diffInDays($date);
                $wave = 0.5 + 0.5 * sin(($dayOffset + $seed * 3) / 3.1);

                $metric = PostMetric::query()->firstOrNew([
                    'content_id' => $schedule->content_id,
                    'date' => $date->toDateString(),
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
