<?php

namespace App\Console\Commands;

use App\Services\News\NewsRefresher;
use Illuminate\Console\Command;

/**
 * Refresh the news rows from the publishers' own feeds.
 *
 * This is the PHP counterpart of `npm run news:refresh` in `narvia-v1-fe`. The rules live in
 * `NewsRefresher`, because the article picker's refresh button runs the same refresh; this command
 * is the terminal entry point and owns only the output.
 */
class RefreshNews extends Command
{
    protected $signature = 'news:refresh
        {--limit=20 : Items kept per edition}
        {--location= : Refresh one edition key or province name}
        {--dry-run : Report what would be written without writing}';

    protected $description = 'Fetch publisher feeds and store the normalised articles';

    public function handle(NewsRefresher $refresher): int
    {
        $only = $this->option('location');

        if (is_string($only) && $only !== '' && $only !== 'national' && ! str_starts_with($only, 'loc-')) {
            $only = 'loc-'.$only;
        }

        try {
            $result = $refresher->refresh(
                only: $only,
                dryRun: (bool) $this->option('dry-run'),
                limit: (int) $this->option('limit'),
            );
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }

        foreach ($result['lines'] as $line) {
            $this->line($line);
        }

        if ($result['stored'] === 0) {
            $this->error('No feed returned valid items; nothing was written.');

            return self::FAILURE;
        }

        $this->info($this->option('dry-run')
            ? "Dry run: {$result['stored']} items ready."
            : "Stored {$result['stored']} items.");

        return self::SUCCESS;
    }
}
