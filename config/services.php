<?php

return [

    'ffmpeg' => [
        'path' => env('FFMPEG_PATH') ?: 'ffmpeg',
    ],

    'yt_dlp' => [
        'path' => env('YT_DLP_PATH') ?: 'yt-dlp',
        'inspect_timeout' => (int) env('YT_DLP_INSPECT_TIMEOUT', 25),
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
        'connect_timeout' => (int) env('GOOGLE_AI_CONNECT_TIMEOUT', 15),
        'timeout' => (int) env('GOOGLE_AI_TIMEOUT', 120),
        'retry_attempts' => (int) env('GOOGLE_AI_RETRY_ATTEMPTS', 2),
        'retry_delay_ms' => (int) env('GOOGLE_AI_RETRY_DELAY_MS', 500),
        'temperature' => (float) env('GOOGLE_AI_TEMPERATURE', 0.7),
    ],

    'river' => [
        // Text generation through an OpenAI-compatible gateway (9router by default). Credentials
        // come from env and are never written to a log or a response.
        'api_key' => env('RIVER_API_KEY'),
        'base_url' => env('RIVER_BASE_URL', 'http://127.0.0.1:20128/v1'),
        'model' => env('RIVER_MODEL'),
        'connect_timeout' => (int) env('RIVER_CONNECT_TIMEOUT', 15),
        // A gateway may fan out to a slow upstream before it answers, so this is the gateway's
        // budget, not a single provider's.
        'timeout' => (int) env('RIVER_TIMEOUT', 120),
        'retry_attempts' => (int) env('RIVER_RETRY_ATTEMPTS', 3),
        'retry_delay_ms' => (int) env('RIVER_RETRY_DELAY_MS', 500),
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
