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
        $sourceUrl = $url;
        $this->guard->assertPublic($url);
        $url = $this->unwrapGoogleImgRes($url);

        if ($this->ytDlp->supports($url)) {
            return [
                'source_url' => $sourceUrl,
                'driver' => 'yt-dlp',
                'items' => $this->ytDlp->extract($url),
            ];
        }

        $direct = $this->direct->tryExtract($url);

        if ($direct !== null) {
            return [
                'source_url' => $sourceUrl,
                'driver' => 'direct',
                'items' => [$direct],
            ];
        }

        return [
            'source_url' => $sourceUrl,
            'driver' => 'html',
            'items' => $this->html->extract($url),
        ];
    }

    /**
     * Google's image result page carries the original file in `imgurl`. Reading that page would
     * only return HTML, so unwrap the target and run the SSRF guard on it before any request.
     */
    private function unwrapGoogleImgRes(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return $url;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $path = (string) ($parts['path'] ?? '');

        if ($path !== '/imgres'
            || ($host !== 'google.com'
                && ! str_ends_with($host, '.google.com')
                && preg_match('/^google\.(?:co\.)?[a-z]{2,3}$/', $host) !== 1)) {
            return $url;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        $target = $query['imgurl'] ?? null;

        if (! is_string($target) || filter_var($target, FILTER_VALIDATE_URL) === false) {
            return $url;
        }

        $scheme = strtolower((string) parse_url($target, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return $url;
        }

        $this->guard->assertPublic($target);

        return $target;
    }
}
