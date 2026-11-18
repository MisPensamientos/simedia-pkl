<?php

namespace App\Exceptions;

use RuntimeException;

/** The provider's daily/free quota is exhausted; retrying in a minute cannot succeed. */
final class ImageProviderQuotaExhaustedException extends RuntimeException {}
