<?php

namespace App\Services\Sentiment;

use App\Services\Media\MediaImporter;
use App\Services\Media\UrlSafetyGuard;
use App\Services\Media\YtDlpMediaExtractor;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Reads one pasted post from a social platform or an ordinary web page.
 *
 * Social links go through yt-dlp first; a public page that yt-dlp cannot read falls back to the
 * same OpenGraph parser used for news pages. A cover is a best-effort extra: a 403 on the thumbnail
 * must not throw away a usable caption and verdict.
 */
final class SentimentPostScraper
{
    private const MAX_HTML_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly UrlSafetyGuard $guard,
        private readonly YtDlpMediaExtractor $ytDlp,
        private readonly MediaImporter $importer,
    ) {}

    public function scrape(string $url): ScrapedPostData
    {
        $this->guard->assertPublic($url);

        if ($this->ytDlp->supports($url)) {
            try {
                return $this->fromYtDlp($url);
            } catch (Throwable) {
                // Public posts often still carry OpenGraph when the actor is blocked or logged out.
                return $this->fromHtml($url);
            }
        }

        return $this->fromHtml($url);
    }

    private function fromYtDlp(string $url): ScrapedPostData
    {
        $result = Process::timeout((int) config('services.yt_dlp.inspect_timeout', 25))->run([
            (string) config('services.yt_dlp.path', 'yt-dlp'),
            '--dump-single-json',
            '--no-download',
            '--no-playlist',
            '--socket-timeout',
            '15',
            $url,
        ]);

        if (! $result->successful()) {
            throw new \RuntimeException('The social post could not be read.');
        }

        $decoded = json_decode(trim($result->output()), true);

        if (! is_array($decoded)) {
            throw new \RuntimeException('The social post returned no data.');
        }

        $entry = $decoded;

        if (isset($decoded['entries']) && is_array($decoded['entries'])) {
            $entry = $decoded['entries'][0] ?? null;
        }

        if (! is_array($entry)) {
            throw new \RuntimeException('The social post returned no entry.');
        }

        $title = $this->text($entry['title'] ?? null);
        $description = $this->text($entry['description'] ?? null);
        $caption = trim(implode("\n\n", array_filter([$title, $description], static fn (string $part): bool => $part !== '')));

        if ($caption === '') {
            throw ValidationException::withMessages([
                'url' => 'The link contains no readable caption or text to analyze.',
            ]);
        }

        $pageUrl = $this->text($entry['webpage_url'] ?? null) ?: $url;
        $thumbnail = $this->text($entry['thumbnail'] ?? null);
        $ext = strtolower($this->text($entry['ext'] ?? null));
        $type = in_array($ext, ['mp4', 'mov', 'webm', 'mkv'], true) ? 'Video' : 'Image';

        return new ScrapedPostData(
            platform: $this->platform($url),
            url: $pageUrl,
            urlHash: $this->urlHash($pageUrl),
            shortCode: $this->text($entry['id'] ?? $entry['display_id'] ?? null) ?: substr($this->urlHash($pageUrl), 0, 16),
            author: $this->text($entry['uploader'] ?? $entry['channel'] ?? $entry['creator'] ?? null),
            caption: $caption,
            hashtags: $this->hashtags($caption),
            likes: $this->integer($entry['like_count'] ?? null),
            comments: $this->integer($entry['comment_count'] ?? null),
            type: $type,
            slideCount: 1,
            imageUrls: $this->cover($thumbnail, $pageUrl),
            publishedAt: $this->timestamp($entry['timestamp'] ?? $entry['upload_date'] ?? null),
        );
    }

    private function fromHtml(string $url): ScrapedPostData
    {
        $response = $this->guard->getFollowingSafeRedirects($url, 15, 5, [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Accept' => 'text/html,application/xhtml+xml',
        ]);

        if (! $response->successful()) {
            throw ValidationException::withMessages(['url' => 'The page could not be read.']);
        }

        $declared = $response->header('Content-Length');

        if (is_numeric($declared) && (int) $declared > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages(['url' => 'The page is too large to inspect.']);
        }

        $body = $response->body();

        if (strlen($body) > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages(['url' => 'The page is too large to inspect.']);
        }

        $finalUrl = (string) ($response->effectiveUri() ?? $url);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($body, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        $meta = [];
        foreach ($xpath->query('//meta') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $key = strtolower($node->getAttribute('property') ?: $node->getAttribute('name'));
            $value = trim($node->getAttribute('content'));

            if ($key !== '' && $value !== '' && ! isset($meta[$key])) {
                $meta[$key] = $value;
            }
        }

        $title = $meta['og:title'] ?? $meta['twitter:title'] ?? $this->text($document->getElementsByTagName('title')->item(0)?->textContent);
        $description = $meta['og:description'] ?? $meta['description'] ?? '';
        $article = $this->articleText($xpath);
        $caption = $description !== '' ? $description : ($article !== '' ? $article : $title);

        if (trim($title) === '' && trim($caption) === '') {
            throw ValidationException::withMessages([
                'url' => 'The link contains no readable caption or text to analyze.',
            ]);
        }

        $image = $meta['og:image'] ?? $meta['twitter:image'] ?? null;
        $site = $meta['og:site_name'] ?? (string) parse_url($finalUrl, PHP_URL_HOST);

        return new ScrapedPostData(
            platform: 'web',
            url: $finalUrl,
            urlHash: $this->urlHash($finalUrl),
            shortCode: substr($this->urlHash($finalUrl), 0, 16),
            author: $site,
            caption: trim($caption),
            hashtags: $this->hashtags($caption),
            likes: 0,
            comments: 0,
            type: 'Article',
            slideCount: 1,
            imageUrls: $image === null ? [] : $this->cover($image, $finalUrl),
            publishedAt: $this->timestamp($meta['article:published_time'] ?? null),
        );
    }

    private function articleText(DOMXPath $xpath): string
    {
        $paragraphs = [];

        foreach ($xpath->query('//article//p') ?: [] as $node) {
            $text = $this->text($node->textContent);

            if ($text !== '') {
                $paragraphs[] = $text;
            }
        }

        if ($paragraphs === []) {
            foreach ($xpath->query('//p') ?: [] as $node) {
                $text = $this->text($node->textContent);

                if ($text !== '') {
                    $paragraphs[] = $text;
                }
            }
        }

        return mb_substr(implode("\n\n", array_slice($paragraphs, 0, 12)), 0, 4000);
    }

    /**
     * @return list<string>
     */
    private function cover(?string $url, string $sourceUrl): array
    {
        if ($url === null || $url === '') {
            return [];
        }

        try {
            $imported = $this->importer->import($url, $sourceUrl, 'image', 'http');

            return [$imported['public_url'] ?: $imported['url']];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    private function hashtags(string $caption): array
    {
        preg_match_all('/#([\p{L}\p{N}_]+)/u', $caption, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    private function platform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        return match (true) {
            $host === 'instagram.com' || str_ends_with($host, '.instagram.com') => 'instagram',
            $host === 'tiktok.com' || str_ends_with($host, '.tiktok.com') => 'tiktok',
            $host === 'youtube.com' || str_ends_with($host, '.youtube.com') || $host === 'youtu.be' => 'youtube',
            $host === 'x.com' || str_ends_with($host, '.x.com') || $host === 'twitter.com' || str_ends_with($host, '.twitter.com') => 'x',
            $host === 'facebook.com' || str_ends_with($host, '.facebook.com') || $host === 'fb.watch' => 'facebook',
            $host === 'threads.net' || str_ends_with($host, '.threads.net') => 'threads',
            $host === 'vimeo.com' || str_ends_with($host, '.vimeo.com') => 'vimeo',
            default => 'web',
        };
    }

    private function urlHash(string $url): string
    {
        return hash('sha256', strtok($url, '#') ?: $url);
    }

    private function timestamp(mixed $value): ?string
    {
        if (is_numeric($value)) {
            return CarbonImmutable::createFromTimestamp((int) $value)->toIso8601String();
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{8}$/', $value) === 1) {
                return CarbonImmutable::createFromFormat('Ymd', $value)->startOfDay()->toIso8601String();
            }

            return CarbonImmutable::parse($value)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 0;
    }
}
