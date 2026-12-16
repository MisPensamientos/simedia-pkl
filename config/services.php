<?php

return [

    'ffmpeg' => [
        'path' => env('FFMPEG_PATH') ?: 'ffmpeg',
    ],

    'yt_dlp' => [
        'path' => env('YT_DLP_PATH') ?: 'yt-dlp',
        'inspect_timeout' => (int) env('YT_DLP_INSPECT_TIMEOUT', 15),
        'download_timeout' => (int) env('YT_DLP_DOWNLOAD_TIMEOUT', 120),
        'max_duration_seconds' => (int) env('YT_DLP_MAX_DURATION_SECONDS', 1200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'image_generation' => [
        // Cloudflare Workers AI is the only image provider; there is no fallback to configure.
        'enabled' => (bool) env('IMAGE_GENERATION_ENABLED', true),
        'google_vision_filter' => (bool) env('IMAGE_GENERATION_GOOGLE_VISION_FILTER', true),
        'rate_limit_per_minute' => (int) env('IMAGE_GENERATION_RATE_LIMIT', 20),
        'cloudflare' => [
            'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
            'api_token' => env('CLOUDFLARE_AI_API_TOKEN'),
            'model' => env('CLOUDFLARE_IMAGE_MODEL', '@cf/black-forest-labs/flux-1-schnell'),
            'steps' => (int) env('CLOUDFLARE_IMAGE_STEPS', 4),
            'timeout' => (int) env('CLOUDFLARE_IMAGE_TIMEOUT', 60),
            'connect_timeout' => (int) env('CLOUDFLARE_IMAGE_CONNECT_TIMEOUT', 10),
            'max_bytes' => (int) env('CLOUDFLARE_IMAGE_MAX_BYTES', 12_582_912),
        ],
    ],

    'ai' => [
        // Primary AI provider for all text jobs, template vision, and image generation ('9router').
        'provider' => env('AI_PROVIDER', '9router'),
    ],

    // Primary OpenAI-compatible 9router gateway for all AI text jobs, template vision, and image generation.
    'ninerouter' => [
        'api_key' => env('NINEROUTER_API_KEY'),
        'base_url' => env('NINEROUTER_BASE_URL') ?: env('NINEROUTER_API_URL') ?: 'http://127.0.0.1:20128/v1',
        'model' => env('NINEROUTER_MODEL', 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017'),
        'vision_model' => env('NINEROUTER_VISION_MODEL'),
        'image_model' => env('NINEROUTER_IMAGE_MODEL', 'cf/@cf/black-forest-labs/flux-1-schnell'),
        'connect_timeout' => (int) env('NINEROUTER_CONNECT_TIMEOUT', 15),
        'timeout' => (int) env('NINEROUTER_TIMEOUT', 120),
        'retry_attempts' => (int) env('NINEROUTER_RETRY_ATTEMPTS', 3),
        'retry_delay_ms' => (int) env('NINEROUTER_RETRY_DELAY_MS', 500),
        'batch_pace_ms' => (int) env('NINEROUTER_BATCH_PACE_MS', 1500),
        'batch_retry_pause_ms' => (int) env('NINEROUTER_BATCH_RETRY_PAUSE_MS', 10_000),
        'temperature' => (float) env('NINEROUTER_TEMPERATURE', 0.7),
    ],

    'apify' => [
        // Instagram reference posts. The token is only ever read from here; a failure names the
        // HTTP status, never the credential.
        'token' => env('APIFY_TOKEN'),
        'base_url' => env('APIFY_BASE_URL', 'https://api.apify.com/v2'),
        'actor' => env('APIFY_INSTAGRAM_ACTOR', 'apify~instagram-scraper'),
        'timeout' => (int) env('APIFY_TIMEOUT', 120),
        // Results older than this are not fetched, so a quiet province keeps its last good rows.
        'newer_than' => env('APIFY_POSTS_NEWER_THAN', '30 days'),
    ],

    'search' => [
        // Reference search provider: 'auto' (prefers Keenable when configured, else Serper), 'keenable', or 'serper'.
        'provider' => env('SEARCH_PROVIDER', 'auto'),
    ],

    'keenable' => [
        // Independent web search & live page/image extraction API. Key is never logged or exposed.
        'api_key' => env('KEENABLE_API_KEY'),
        'base_url' => env('KEENABLE_BASE_URL', 'https://api.keenable.ai'),
        'timeout' => (int) env('KEENABLE_TIMEOUT', 20),
        'search_mode' => env('KEENABLE_SEARCH_MODE', 'realtime'),
        'cache_minutes' => (int) env('KEENABLE_CACHE_MINUTES', 60),
    ],

    'serper' => [
        // Google Search & News API for the Search module. Key is never logged or exposed.
        'api_key' => env('SERPER_API_KEY'),
        'base_url' => env('SERPER_BASE_URL', 'https://google.serper.dev'),
        'timeout' => (int) env('SERPER_TIMEOUT', 15),
        'country' => env('SERPER_COUNTRY', 'id'),
        'language' => env('SERPER_LANGUAGE', 'id'),
        'cache_minutes' => (int) env('SERPER_CACHE_MINUTES', 60),
    ],

    'composio' => [
        // The platform API key; it never reaches a log line or a response body.
        'api_key' => env('COMPOSIO_API_KEY'),
        'base_url' => env('COMPOSIO_BASE_URL', 'https://backend.composio.dev'),
        // The Instagram auth config used to start a connection. When empty, the client looks for an
        // existing one and creates it if there is none.
        'auth_config_id' => env('COMPOSIO_AUTH_CONFIG_ID'),
        'tool_version' => env('COMPOSIO_TOOL_VERSION', '20260915_00'),
        'timeout' => (int) env('COMPOSIO_TIMEOUT', 120),
    ],

];
