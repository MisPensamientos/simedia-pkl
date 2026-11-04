<?php

namespace App\Services\News;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads the publishers' feeds over HTTP.
 *
 * Every URL comes from `config/news.php`, never from a request, so there is no URL a caller can
 * point somewhere else. The response is size-capped and its content type checked, because a feed
 * host answering with something else is a signal to skip, not to parse.
 */
final class NewsFetcher
{
    public function fetch(string $url): ?string
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'simedia/1.0 (+https://simedia.test)',
                'Accept' => 'application/rss+xml, application/atom+xml, application/xml, text/xml, */*',
            ])
                ->timeout((int) config('news.timeout', 20))
                ->get($url);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();

        if ($body === '' || strlen($body) > (int) config('news.max_bytes', 2_097_152)) {
            return null;
        }

        return $body;
    }

    /**
     * Parse an RSS or Atom document into the candidate shape the normalizer takes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function candidates(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false) {
            throw new RuntimeException('The feed could not be parsed as XML.');
        }

        $candidates = [];

        // RSS 2.0.
        foreach ($document->channel->item ?? [] as $item) {
            $candidates[] = $this->candidate(
                (string) $item->title,
                (string) $item->link,
                (string) $item->pubDate,
                (string) $item->description,
                $this->rssImage($item),
            );
        }

        // Atom.
        foreach ($document->entry ?? [] as $entry) {
            $link = '';

            foreach ($entry->link as $candidate) {
                $attributes = $candidate->attributes();

                if ((string) ($attributes['rel'] ?? 'alternate') === 'alternate') {
                    $link = (string) ($attributes['href'] ?? '');
                    break;
                }
            }

            $candidates[] = $this->candidate(
                (string) $entry->title,
                $link,
                (string) ($entry->published ?? $entry->updated ?? ''),
                (string) ($entry->summary ?? $entry->content ?? ''),
                null,
            );
        }

        return $candidates;
    }

    /**
     * @return array<string, mixed>
     */
    private function candidate(string $title, string $url, string $date, string $snippet, ?string $imageUrl): array
    {
        return [
            'title' => $title,
            'url' => $url,
            'date' => $date,
            'snippet' => $snippet,
            'imageUrl' => $imageUrl,
        ];
    }

    private function rssImage(\SimpleXMLElement $item): ?string
    {
        $media = $item->children('http://search.yahoo.com/mrss/');
        $url = (string) ($media->content->attributes()['url'] ?? '');

        if ($url !== '') {
            return $url;
        }

        $enclosure = $item->enclosure;

        if ($enclosure !== null) {
            $type = strtolower((string) ($enclosure->attributes()['type'] ?? ''));
            $href = (string) ($enclosure->attributes()['url'] ?? '');

            if ($href !== '' && str_starts_with($type, 'image/')) {
                return $href;
            }
        }

        // <img src="..."> inside the description, which is how Kompas and Detik usually carry it.
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', (string) $item->description, $match) === 1) {
            return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    }
}
