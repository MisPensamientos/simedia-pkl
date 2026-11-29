<?php

namespace App\Services\Sentiment;

final readonly class ScrapedPostData
{
    /**
     * @param  list<string>  $hashtags
     * @param  list<string>  $imageUrls
     * @param  list<array{type: 'image'|'video', url: string, cover_url: ?string}>  $mediaItems
     */
    public function __construct(
        public string $platform,
        public string $url,
        public string $urlHash,
        public string $shortCode,
        public string $author,
        public string $caption,
        public array $hashtags,
        public int $likes,
        public int $comments,
        public string $type,
        public int $slideCount,
        public array $imageUrls,
        public ?string $publishedAt,
        public ?string $aspect = null,
        public ?string $videoUrl = null,
        public ?string $pendingCoverUrl = null,
        public ?string $pendingVideoUrl = null,
        public ?string $pendingVideoImportMode = null,
        public array $mediaItems = [],
    ) {}
}
