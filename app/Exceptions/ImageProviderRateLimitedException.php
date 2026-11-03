<?php

namespace App\Exceptions;

use RuntimeException;

/** The provider asked us to slow down; `retryAfter` carries its Retry-After when it sent one. */
class ImageProviderRateLimitedException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
