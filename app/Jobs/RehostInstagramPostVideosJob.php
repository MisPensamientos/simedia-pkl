<?php

namespace App\Jobs;

use App\Models\InstagramPost;
use App\Services\Instagram\PostVideoStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Rehosts scraped Instagram Reels videos onto local storage asynchronously so the reference
 * refresh finishes quickly without blocking on large MP4 downloads.
 */
class RehostInstagramPostVideosJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  array<int, string>  $videoUrls  map of InstagramPost ID => remote CDN video URL
     */
    public function __construct(public readonly array $videoUrls)
    {
        $this->onQueue('batch');
    }

    public function handle(PostVideoStore $videos): void
    {
        if ($this->videoUrls === []) {
            return;
        }

        $stored = $videos->downloadMany($this->videoUrls);

        foreach ($stored as $postId => $localUrl) {
            InstagramPost::query()
                ->whereKey($postId)
                ->update(['video_url' => $localUrl]);
        }
    }
}
