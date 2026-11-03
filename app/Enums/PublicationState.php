<?php

namespace App\Enums;

/** Logical publication state, matching the `PublicationState` union in TypeScript. */
enum PublicationState: string
{
    case Pending = 'PENDING';
    case Submitting = 'SUBMITTING';
    case Published = 'PUBLISHED';
    case Failed = 'FAILED';
    case Unknown = 'UNKNOWN';
    case Cancelled = 'CANCELLED';
}
