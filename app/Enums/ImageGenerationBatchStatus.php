<?php

namespace App\Enums;

/**
 * Status of one image batch.
 *
 * `Waiting` is what the operator sees when the provider's quota is spent: the batch is still alive
 * and the job re-dispatches itself at `next_attempt_at`.
 */
enum ImageGenerationBatchStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Waiting = 'waiting';
    case Completed = 'completed';
    case Partial = 'partial';
    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Partial, self::Failed], true);
    }
}
