<?php

namespace App\Support;

/**
 * Shared HTTP User-Agent headers for outbound news, media, and sentiment fetchers.
 */
final class HttpUserAgent
{
    public const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    public const MEDIA_SCRAPER = 'Mozilla/5.0 (compatible; SimediaMediaScraper/1.0)';

    public const SENTIMENT_SCRAPER = 'Mozilla/5.0 (compatible; SimediaSentimentScraper/1.0)';
}
