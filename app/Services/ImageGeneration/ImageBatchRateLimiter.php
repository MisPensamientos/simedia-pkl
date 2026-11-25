<?php

namespace App\Services\ImageGeneration;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The provider's quota is global per API key, not per user or per tab.
 *
 * Usage times live in the cache so every batch shares one budget. `reserve()` returns the seconds
 * to wait: zero means a slot was taken.
 */
final class ImageBatchRateLimiter
{
    public function __construct(private readonly int $windowSeconds = 60) {}

    public function limit(): int
    {
        return max(1, (int) config('services.image_generation.rate_limit_per_minute', 20));
    }

    /**
     * @return int zero when a slot was reserved; the seconds to wait when the window is full
     */
    public function reserve(): int
    {
        $key = $this->key();
        $limit = $this->limit();
        $window = $this->windowSeconds;

        try {
            return Cache::lock($key.':lock', 5)->block(3, function () use ($key, $limit, $window): int {
                $now = now()->getTimestamp();
                $timestamps = $this->recent($key, $now, $window);

                if (count($timestamps) >= $limit) {
                    return $this->waitFor($timestamps, $now, $window);
                }

                $timestamps[] = $now;
                Cache::put($key, $timestamps, $window * 2);

                return 0;
            });
        } catch (LockTimeoutException) {
            return max(1, $this->availableIn());
        }
    }

    public function availableIn(): int
    {
        $now = now()->getTimestamp();
        $timestamps = $this->recent($this->key(), $now, $this->windowSeconds);

        return count($timestamps) < $this->limit()
            ? 0
            : $this->waitFor($timestamps, $now, $this->windowSeconds);
    }

    public function reset(): void
    {
        Cache::forget($this->key());
    }

    /**
     * @return list<int>
     */
    private function recent(string $key, int $now, int $window): array
    {
        $timestamps = Cache::get($key, []);

        if (! is_array($timestamps)) {
            return [];
        }

        return array_values(array_filter(
            $timestamps,
            fn (mixed $timestamp): bool => is_int($timestamp) && $timestamp > $now - $window
        ));
    }

    /**
     * @param  list<int>  $timestamps
     */
    private function waitFor(array $timestamps, int $now, int $window): int
    {
        $oldest = min($timestamps);

        return max(1, $oldest + $window - $now);
    }

    private function key(): string
    {
        return 'image-generation:quota';
    }
}
