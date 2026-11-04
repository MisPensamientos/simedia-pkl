<?php

namespace App\Enums;

/** Progress of one AI text request. Lowercase because the field is a status, not a domain value. */
enum AiGenerationStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }
}
