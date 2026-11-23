<?php

namespace App\Exceptions\Publishing;

use RuntimeException;
use Throwable;

/**
 * A failure at the Composio boundary.
 *
 * A null `statusCode` means no HTTP response could be confirmed (timeout, connection error); callers
 * treat that as an uncertain outcome, not a definite failure.
 */
class ComposioException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly ?string $logId = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** True when Composio refused the call for rate limiting rather than the account failing. */
    public function isRateLimited(): bool
    {
        return $this->statusCode === 429;
    }
}
