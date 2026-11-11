<?php

namespace App\Console\Commands;

use App\Models\InstagramAccount;
use App\Services\Instagram\PostRefresher;
use Illuminate\Console\Command;

/**
 * Refresh the reference posts for the provinces that have an account.
 *
 * Same work as the picker's refresh button, for an operator who prefers the terminal. Not scheduled:
 * every run spends Apify credit, so it happens only when someone asks for it.
 */
class RefreshInstagramPosts extends Command
{
    protected $signature = 'instagram-posts:refresh
                            {--province= : Refresh one province only}
                            {--force : Spend Apify even when the stored rows are still fresh}';

    protected $description = 'Fetch Instagram reference posts for the provinces with an account';

    public function handle(PostRefresher $refresher): int
    {
        $only = $this->option('province');

        $provinces = InstagramAccount::query()
            ->whereNotNull('location')
            ->where('location', '<>', '')
            ->when(is_string($only) && $only !== '', fn ($query) => $query->where('location', $only))
            ->distinct()
            ->orderBy('location')
            ->pluck('location')
            ->map(static fn ($location): string => (string) $location)
            ->values();

        if ($provinces->isEmpty()) {
            $this->warn('No account has a province, so there is nothing to refresh.');

            return self::SUCCESS;
        }

        $force = (bool) $this->option('force');

        foreach ($provinces as $province) {
            $result = $refresher->refresh($province, $force);

            if ($result['warning'] !== null) {
                $this->warn($result['warning']);

                continue;
            }

            $this->line("{$province}: {$result['stored']} posts stored.");
        }

        return self::SUCCESS;
    }
}
