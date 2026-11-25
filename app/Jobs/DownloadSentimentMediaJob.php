<?php

namespace App\Jobs;

use App\Models\SentimentPost;
use App\Services\Media\MediaImporter;
use App\Services\Sentiment\SentimentPostScraper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Mirrors scraped cover and video media to local storage asynchronously so URL ingest returns fast.
 */
class DownloadSentimentMediaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 150;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(
        public readonly int $sentimentPostId,
        public readonly string $sourceUrl,
        public readonly ?string $coverUrl = null,
        public readonly ?string $videoUrl = null,
        public readonly ?string $videoImportMode = null,
    ) {}

    public function handle(MediaImporter $importer): void
    {
        $post = SentimentPost::query()->find($this->sentimentPostId);

        if (! $post instanceof SentimentPost) {
            return;
        }

        $updates = [];

        if (is_string($this->coverUrl) && $this->coverUrl !== '') {
            try {
                $imported = $importer->import($this->coverUrl, $this->sourceUrl, 'image', 'http');
                $storedCover = $imported['public_url'] ?: $imported['url'];

                if (is_string($storedCover) && $storedCover !== '') {
                    $updates['image_urls'] = [$storedCover];
                }

                if ($post->aspect === null) {
                    $aspect = SentimentPostScraper::classifyAspect(
                        $imported['width'] ?? null,
                        $imported['height'] ?? null,
                    );

                    if ($aspect !== null) {
                        $updates['aspect'] = $aspect;
                    }
                }
            } catch (Throwable) {
                // Best-effort mirror; keep the existing thumbnail URL if the CDN refuses.
            }
        }

        if (is_string($this->videoUrl) && $this->videoUrl !== ''
            && in_array($this->videoImportMode, ['http', 'yt-dlp'], true)) {
            try {
                $imported = $importer->import($this->videoUrl, $this->sourceUrl, 'video', $this->videoImportMode);
                $storedVideo = $imported['public_url'] ?: $imported['url'];

                if (is_string($storedVideo) && $storedVideo !== '') {
                    $updates['video_url'] = $storedVideo;
                }
            } catch (Throwable) {
                // Best-effort local video copy; preview falls back to cover image.
            }
        }

        if ($updates !== []) {
            $post->forceFill($updates)->save();
        }
    }
}
