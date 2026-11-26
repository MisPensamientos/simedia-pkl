<?php

namespace App\Events;

use App\Models\Content;
use App\Models\ContentVersion;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a batch draft is edited with sibling sync enabled so all accounts sharing the same
 * source story in that batch receive the updated copy while keeping their own handle and template.
 */
class BatchSiblingContentUpdated
{
    use Dispatchable, SerializesModels;

    public int $syncedCount = 0;

    public function __construct(
        public readonly Content $sourceContent,
        public readonly ContentVersion $sourceVersion,
    ) {}
}
