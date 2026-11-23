<?php

namespace App\Console\Commands;

use App\Exceptions\Publishing\ComposioException;
use App\Models\InstagramAccount;
use App\Services\Composio\InstagramAccountLifecycleService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class VerifyInstagramAccounts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'accounts:verify
        {--account=* : Only these InstagramAccount ids}
        {--limit=0 : Max accounts checked}
        {--sleep=250 : Milliseconds between provider calls}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verify active Instagram account connections against Composio';

    /**
     * Execute the console command.
     */
    public function handle(InstagramAccountLifecycleService $lifecycle): int
    {
        $accountIds = array_values(array_filter(
            array_map(static fn (mixed $value): int => (int) $value, (array) $this->option('account')),
            static fn (int $id): bool => $id > 0,
        ));
        $limit = max(0, (int) $this->option('limit'));
        $sleepMs = max(0, (int) $this->option('sleep'));

        $query = InstagramAccount::query()
            ->with('user')
            ->whereNull('superseded_at')
            ->whereNotNull('connected_account_id')
            ->whereIn('status', [
                InstagramAccount::STATUS_CONNECTED,
                InstagramAccount::STATUS_ERROR,
            ])
            ->when($accountIds !== [], fn ($q) => $q->whereIn('id', $accountIds))
            ->orderByRaw('CASE WHEN last_verified_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('last_verified_at')
            ->orderBy('id');

        $checked = 0;
        $connected = 0;
        $disconnected = 0;
        $error = 0;
        $rateLimited = false;
        /** @var list<string> $flagged */
        $flagged = [];

        // Fetch ordered ids once so updating `last_verified_at` during verification never shifts
        // chunk offsets, while preserving oldest-verified-first ordering for `--limit`.
        $idsQuery = (clone $query)->select('id');
        if ($limit > 0) {
            $idsQuery->limit($limit);
        }

        /** @var Collection<int, int> $candidateIds */
        $candidateIds = $idsQuery->pluck('id');

        foreach ($candidateIds->chunk(25) as $chunkIds) {
            $accounts = InstagramAccount::query()
                ->with('user')
                ->whereIn('id', $chunkIds->all())
                ->get()
                ->keyBy('id');

            foreach ($chunkIds as $id) {
                $account = $accounts->get($id);

                if (! $account instanceof InstagramAccount) {
                    continue;
                }

                if ($checked > 0 && $sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }

                $checked++;

                try {
                    $verified = $lifecycle->verify($account);
                    $status = $verified->status;
                    $handle = $verified->displayHandle() ?: (string) $verified->id;

                    if ($status === InstagramAccount::STATUS_CONNECTED) {
                        $connected++;
                    } elseif ($status === InstagramAccount::STATUS_DISCONNECTED) {
                        $disconnected++;
                        $flagged[] = "{$handle} (disconnected)";
                    } else {
                        $error++;
                        $flagged[] = "{$handle} (error)";
                    }
                } catch (ComposioException $exception) {
                    if ($exception->isRateLimited()) {
                        $rateLimited = true;
                        $this->warn("Rate limited by Composio after {$checked} account(s); stopping remaining checks.");

                        break 2;
                    }

                    $error++;
                    $handle = $account->displayHandle() ?: (string) $account->id;
                    $flagged[] = "{$handle} (error)";

                    Log::warning('accounts:verify failed for account', [
                        'account_id' => $account->id,
                        'message' => $exception->getMessage(),
                    ]);
                } catch (Throwable $exception) {
                    $error++;
                    $handle = $account->displayHandle() ?: (string) $account->id;
                    $flagged[] = "{$handle} (error)";

                    Log::warning('accounts:verify failed for account', [
                        'account_id' => $account->id,
                        'message' => $exception->getMessage(),
                    ]);
                }
            }
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['checked', $checked],
                ['connected', $connected],
                ['disconnected', $disconnected],
                ['error', $error],
            ],
        );

        if ($flagged !== []) {
            $this->warn('Accounts requiring attention: '.implode(', ', $flagged));
        }

        if ($rateLimited) {
            $this->warn('Run stopped early due to Composio rate limiting; remaining accounts were left untouched.');
        }

        return $rateLimited ? self::FAILURE : self::SUCCESS;
    }
}
