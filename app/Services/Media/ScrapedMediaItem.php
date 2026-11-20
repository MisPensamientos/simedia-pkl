<?php

namespace App\Services\Media;

/**
 * One media candidate the operator can choose from.
 *
 * `size_bytes` and `duration` are only what the source claimed; the importer checks the downloaded
 * bytes again before anything is stored.
 */
final readonly class ScrapedMediaItem
{
    public string $id;

    public function __construct(
        public string $kind,
        public string $url,
        public string $import_mode,
        public ?string $preview_url = null,
        public ?int $width = null,
        public ?int $height = null,
        public ?int $duration = null,
        public ?int $size_bytes = null,
        public bool $too_large = false,
        public ?string $reason = null,
        ?string $id = null,
    ) {
        $this->id = $id ?? substr(hash('sha256', $kind.'|'.$url), 0, 16);
    }

    /**
     * @return array{id: string, kind: string, url: string, preview_url: ?string, width: ?int, height: ?int, duration: ?int, size_bytes: ?int, import_mode: string, too_large: bool, reason: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'url' => $this->url,
            'preview_url' => $this->preview_url,
            'width' => $this->width,
            'height' => $this->height,
            'duration' => $this->duration,
            'size_bytes' => $this->size_bytes,
            'import_mode' => $this->import_mode,
            'too_large' => $this->too_large,
            'reason' => $this->reason,
        ];
    }
}
