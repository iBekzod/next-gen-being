<?php

/*
 * Profile Builder mobile backend (M1). Secrets live ONLY in .env (never here).
 */

return [
    // Host that serves the mobile API (/api/v1/...) and public profile pages.
    'domain' => env('PROFILE_DOMAIN') ?: 'profile.nextgenbeing.com',

    // Key prefix for every cache/redis key and cache store used by this module.
    'cache_prefix' => env('PROFILE_CACHE_PREFIX', 'profile:'),
    'cache_store' => env('PROFILE_CACHE_STORE'),

    // Mail from-address owner (email-code login). Empty = app default.
    'owner_email' => env('PROFILE_OWNER_EMAIL'),

    'auth' => [
        'access_ttl_minutes' => (int) env('PROFILE_ACCESS_TTL_MINUTES', 15),
        'refresh_ttl_days' => (int) env('PROFILE_REFRESH_TTL_DAYS', 60),

        'google' => [
            // Comma separated OAuth client IDs (web + iOS + Android) accepted as `aud`.
            'client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('PROFILE_GOOGLE_CLIENT_IDS', ''))))),
            // Required by default: a stolen id_token cannot be replayed without a server-issued nonce.
            'require_nonce' => (bool) env('PROFILE_GOOGLE_REQUIRE_NONCE', true),
            'jwks_url' => 'https://www.googleapis.com/oauth2/v3/certs',
            'issuers' => ['https://accounts.google.com', 'accounts.google.com'],
        ],
        'apple' => [
            // Bundle id(s) / services id accepted as `aud`.
            'client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('PROFILE_APPLE_CLIENT_IDS', ''))))),
            'jwks_url' => 'https://appleid.apple.com/auth/keys',
            'issuer' => 'https://appleid.apple.com',
            // For Apple token revoke on account deletion (empty = revoke skipped and logged).
            'team_id' => env('PROFILE_APPLE_TEAM_ID'),
            'key_id' => env('PROFILE_APPLE_KEY_ID'),
            'private_key' => env('PROFILE_APPLE_PRIVATE_KEY'),
            'client_id' => env('PROFILE_APPLE_REVOKE_CLIENT_ID'),
            'token_url' => 'https://appleid.apple.com/auth/token',
            'revoke_url' => 'https://appleid.apple.com/auth/revoke',
        ],
        'jwks_cache_seconds' => 3600,
        'nonce_ttl_seconds' => 300,

        'email_code' => [
            'ttl_minutes' => 10,
            'max_attempts' => 3,
            'block_minutes' => 15,
            'resend_seconds' => 60,
            'per_day' => 10,
        ],
        'phone_otp' => [
            // Default OFF: no SMS provider decided yet (owner question 7).
            'enabled' => (bool) env('PROFILE_PHONE_OTP_ENABLED', false),
            'ttl_minutes' => 5,
            'max_attempts' => 3,
            'block_minutes' => 15,
            'resend_seconds' => 60,
            'per_day' => 5,
        ],
    ],

    'rate_limits' => [
        'auth_per_minute' => 10,
        'slug_check_per_minute' => 30,
        'api_per_minute' => 120,
    ],

    'account' => [
        'deletion_grace_days' => 30,
        'slug_hold_days' => 90,
        'slug_change_interval_days' => 30,
        'slug_redirect_days' => 30,
        'free_profiles' => 1,
    ],

    'slug' => [
        'min' => 3,
        'max' => 40,
        // Exact names nobody may register (also checked after homoglyph folding).
        'reserved' => [
            'app', 'login', 'logout', 'signin', 'signup', 'register', 'auth', 'api', 'admin', 'administrator',
            'www', 'mail', 'email', 'ftp', 'cdn', 'static', 'assets', 'media', 'img', 'images', 'files',
            'help', 'support', 'contact', 'about', 'terms', 'privacy', 'legal', 'security', 'status', 'blog',
            'docs', 'dashboard', 'settings', 'account', 'profile', 'profiles', 'me', 'user', 'users', 'root',
            'sitemap', 'robots', 'favicon', 'og', 'pdf', 'qr', 'embed', 'preview', 'templates', 'pricing',
            'checkout', 'billing', 'payment', 'webhook', 'webhooks', 'config', 'health', 'up', 'staging', 'test',
            'null', 'undefined', 'ru', 'uz', 'en', 'oz', 'bekzod', 'posts', 'post', 'tutorials', 'go', 'search',
            'nextgenbeing', 'ngb', 'mystatus', 'official', 'staff', 'team', 'moderator', 'mod', 'owner',
        ],
        // Brand / famous-name stems: slug equal or starting with these (after folding) is blocked.
        'protected_stems' => [
            'nextgenbeing', 'mystatus', 'anthropic', 'openai', 'google', 'apple', 'facebook', 'instagram',
            'telegram', 'whatsapp', 'tiktok', 'youtube', 'microsoft', 'amazon', 'paypal', 'payme', 'click',
            'uzum', 'uzcard', 'humo', 'kapitalbank', 'mirziyoyev', 'elonmusk', 'billgates', 'durov', 'zuckerberg',
        ],
        // Official-looking affixes: admin-foo, foo-official, support-x ...
        'impersonation_affixes' => ['admin', 'support', 'official', 'staff', 'moderator', 'security', 'help', 'team', 'verified', 'service'],
    ],

    'defaults' => [
        'min_app_version' => ['default' => '1.0.0', 'ios' => null, 'android' => null],
        'maintenance' => ['enabled' => false, 'message' => null],
        'quotas' => ['chat_per_month' => 30, 'files_per_month' => 5, 'free_profiles' => 1, 'upload_max_mb' => 10],
        'flags' => ['phone_otp' => false, 'apple_login' => true, 'google_login' => true, 'email_login' => true],
        'announcement' => null,
    ],

    'idempotency_ttl_hours' => 24,

    'idempotency' => [
        // Seconds after which a claim that never got a response is considered abandoned (per endpoint; default 60).
        'claim_seconds' => 60,
        // Momentary conditions: never stored, the key is freed (>= 500, 401, 423, 426, 429 are transient by status).
        'transient_statuses' => [401, 423, 426, 429],
        'transient_codes' => [
            'chat_busy', 'version_conflict', 'rate_limited', 'quota_exceeded', 'daily_limit', 'ai_new_account_limit',
            'ai_bad_output', 'ai_budget', 'provider_unavailable', 'maintenance', 'ai_timeout',
        ],
    ],
];
