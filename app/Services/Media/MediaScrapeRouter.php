<?php

namespace App\Services\Media;

final class MediaScrapeRouter
{
    public function __construct(
        private readonly UrlSafetyGuard $guard,
        private readonly DirectMediaExtractor $direct,
        private readonly YtDlpMediaExtractor $ytDlp,
        private readonly HtmlMediaExtractor $html,
    ) {}

    /**
     * @return array{source_url: string, driver: string, items: list<ScrapedMediaItem>}
     */
    public function scrape(string $url): array
    {
        $this->guard->assertPublic($url);

        if ($this->ytDlp->supports($url)) {
            return [
                'source_url' => $url,
                'driver' => 'yt-dlp',
                'items' => $this->ytDlp->extract($url),
            ];
        }

        $direct = $this->direct->tryExtract($url);

        if ($direct !== null) {
            return [
                'source_url' => $url,
                'driver' => 'direct',
                'items' => [$direct],
            ];
        }

        return [
            'source_url' => $url,
            'driver' => 'html',
            'items' => $this->html->extract($url),
        ];
    }
}
