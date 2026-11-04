<?php

namespace App\Services\Publishing;

use Carbon\Carbon;

/**
 * What one successful publish produced.
 *
 * Kept as a value object so the job records fields rather than positional arguments.
 */
final class PublicationResult
{
    public function __construct(
        public readonly string $externalContainerId,
        public readonly string $externalPostId,
        public readonly ?string $publicationUrl = null,
        public readonly ?Carbon $publishedAt = null,
        public readonly string $publishedVia = 'composio',
    ) {}
}
