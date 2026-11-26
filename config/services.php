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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'image_generation' => [
        // Cloudflare Workers AI is the only image provider; there is no fallback to configure.
        'enabled' => (bool) env('IMAGE_GENERATION_ENABLED', true),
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

    'google_ai' => [
        'api_key' => env('GOOGLE_AI_API_KEY'),
        'base_url' => env('GOOGLE_AI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'model' => env('GOOGLE_AI_MODEL', 'gemini-3.5-flash'),
        'fallback_model' => env('GOOGLE_AI_FALLBACK_MODEL'),
        'connect_timeout' => (int) env('GOOGLE_AI_CONNECT_TIMEOUT', 8),
        'timeout' => (int) env('GOOGLE_AI_TIMEOUT', 20),
        'retry_attempts' => (int) env('GOOGLE_AI_RETRY_ATTEMPTS', 4),
        'retry_delay_ms' => (int) env('GOOGLE_AI_RETRY_DELAY_MS', 1500),
        'batch_pace_ms' => (int) env('GOOGLE_AI_BATCH_PACE_MS', 1500),
        'batch_retry_pause_ms' => (int) env('GOOGLE_AI_BATCH_RETRY_PAUSE_MS', 10_000),
        'rate_limit_cooldown_seconds' => (int) env('GOOGLE_AI_RATE_LIMIT_COOLDOWN_SECONDS', 90),
        'temperature' => (float) env('GOOGLE_AI_TEMPERATURE', 0.7),
        'thinking_budget' => (int) env('GOOGLE_AI_THINKING_BUDGET', 0),
    ],

    // Optional last-resort OpenAI-compatible fallback used only when every Google AI model fails transiently.
    'river' => [
        'api_key' => env('RIVER_API_KEY'),
        'base_url' => env('RIVER_BASE_URL'),
        'model' => env('RIVER_MODEL'),
        'connect_timeout' => (int) env('RIVER_CONNECT_TIMEOUT', 8),
        'timeout' => (int) env('RIVER_TIMEOUT', 25),
    ],

    'apify' => [
        // Instagram reference posts. The token is only ever read from here; a failure names the
        // HTTP status, never the credential.
        'token' => env('APIFY_TOKEN'),
        'base_url' => env('APIFY_BASE_URL', 'https://api.apify.com/v2'),
        'actor' => env('APIFY_INSTAGRAM_ACTOR', 'apify~instagram-scraper'),
        // Sentiment needs caption search; the hashtag actor above cannot do it. Unset means the
        // feature reports the missing actor instead of pretending it works.
        'keyword_actor' => env('APIFY_KEYWORD_ACTOR') ?: 'themineworks~instagram-keyword-posts-scraper',
        'timeout' => (int) env('APIFY_TIMEOUT', 120),
        // Results older than this are not fetched, so a quiet province keeps its last good rows.
        'newer_than' => env('APIFY_POSTS_NEWER_THAN', '30 days'),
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
