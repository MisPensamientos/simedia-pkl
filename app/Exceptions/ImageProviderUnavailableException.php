<?php

namespace App\Exceptions;

use RuntimeException;

/** The provider could not be reached or refused the request transiently. */
class ImageProviderUnavailableException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
