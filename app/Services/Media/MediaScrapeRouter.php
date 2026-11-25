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
     * @return array{source_url: string, source_label: ?string, driver: string, items: list<ScrapedMediaItem>}
     */
    public function scrape(string $url): array
    {
        $sourceUrl = $url;
        $this->guard->assertPublic($url);
        $url = $this->unwrapGoogleImgRes($url);

        if ($this->ytDlp->supports($url)) {
            $items = $this->ytDlp->extract($url);

            return [
                'source_url' => $sourceUrl,
                'source_label' => $this->ytDlp->lastSourceLabel() ?? $this->labelFromUrl($url),
                'driver' => 'yt-dlp',
                'items' => $items,
            ];
        }

        $direct = $this->direct->tryExtract($url);

        if ($direct !== null) {
            return [
                'source_url' => $sourceUrl,
                'source_label' => $this->labelFromUrl($url),
                'driver' => 'direct',
                'items' => [$direct],
            ];
        }

        $items = $this->html->extract($url);

        return [
            'source_url' => $sourceUrl,
            'source_label' => $this->html->lastSourceLabel() ?? $this->labelFromUrl($url),
            'driver' => 'html',
            'items' => $items,
        ];
    }

    private function labelFromUrl(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^(?:www|m|amp)\./', '', $host) ?? $host;

        if ($host === '') {
            return null;
        }

        if ($host === 'instagram.com' || str_ends_with($host, '.instagram.com')) {
            $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
            $first = explode('/', $path)[0] ?? '';

            if ($first !== '' && ! in_array(strtolower($first), ['p', 'reel', 'reels', 'tv', 'stories', 'explore'], true)) {
                return '@'.ltrim($first, '@');
            }
        }

        return ucfirst($host);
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
