<?php

namespace App\Jobs;

use App\Services\Instagram\PostRefresher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Refreshes one province's reference posts outside the web request.
 *
 * Apify and the image pool can outlive a request; the picker polls the cache key instead of holding
 * a connection open. A failed job writes the failure, never leaves the key queued.
 */
class RefreshInstagramPostsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $userId,
        public string $province,
        public bool $force,
    ) {}

    public static function statusKey(int $userId, string $province): string
    {
        return 'instagram-refresh:'.$userId.':'.md5($province);
    }

    public function handle(PostRefresher $refresher): void
    {
        $key = self::statusKey($this->userId, $this->province);

        Cache::put($key, ['status' => 'running', 'stored' => 0, 'warning' => null], 3600);

        try {
            $result = $refresher->refresh($this->province, $this->force);

            Cache::put($key, [
                'status' => 'done',
                'stored' => $result['stored'],
                'warning' => $result['warning'],
            ], 3600);
        } catch (Throwable $exception) {
            Cache::put($key, [
                'status' => 'failed',
                'stored' => 0,
                'warning' => $exception->getMessage(),
            ], 3600);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::put(self::statusKey($this->userId, $this->province), [
            'status' => 'failed',
            'stored' => 0,
            'warning' => $exception?->getMessage() ?? 'The refresh failed.',
        ], 3600);
    }
}
