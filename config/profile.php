<?php

/*
 * Profile Builder mobile backend (M1). Secrets live ONLY in .env (never here).
 */

return [
    // Host that serves the mobile API (/api/v1/...) and public profile pages. Production host is portfolio.nextgenbeing.com.
    // The legacy owner-page host profile.nextgenbeing.com is bound separately in routes/web.php (Route::domain, `/` only);
    // keep the two DIFFERENT, otherwise that single route would shadow the profile host root.
    'domain' => env('PROFILE_DOMAIN') ?: 'portfolio.nextgenbeing.com',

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
        'chat_per_minute' => 10,
        'cv_per_hour' => 5,
        'export_per_hour' => 6,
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
            // public paths of the template site renderer (templates plan 6.1)
            'credits', 'profile-static', 'uploads', 'photo', 'exports',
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
        'quotas' => [
            'chat_per_month' => 30, 'files_per_month' => 5, 'free_profiles' => 1, 'upload_max_mb' => 10,
            'chat_per_day' => 10, 'ai_new_account_per_ip_per_day' => 20,
        ],
        // Fail-closed: AI is OFF until the owner enables it AND sets a daily call limit (null = off). Admin changes these at runtime.
        'ai' => ['enabled' => false, 'daily_calls_limit' => null],
        // Social logins are OFF without client IDs; with IDs they are on unless an app_config row switches them off (AppConfigService::all).
        'flags' => ['phone_otp' => false, 'apple_login' => false, 'google_login' => false, 'email_login' => true],
        'announcement' => null,
    ],

    'idempotency_ttl_hours' => 24,

    'cv' => [
        // With QUEUE_CONNECTION=sync the extraction + AI call would run INSIDE the HTTP request (up to ~4 min, the client
        // polls a job that is already finished or times out). POST /cv therefore answers 503 provider_unavailable unless a
        // real queue is configured. Set true only for local/dev.
        'allow_sync_queue' => (bool) env('PROFILE_CV_ALLOW_SYNC_QUEUE', false),
        // Queue name. The existing `nextgenbeing-queue.service` runs `queue:work` WITHOUT --queue, i.e. only `default`: a job on
        // another queue would never run. Default stays `default`; for a dedicated `cv` queue add `--queue=cv,default` to that unit
        // (and keep redis `retry_after` > the job timeout of 600 s).
        'queue' => env('PROFILE_CV_QUEUE', 'default'),
        'max_upload_mb' => 10,
        // Binaries (null = look them up in PATH). tesseract is NOT installed on the servers we know; images then end as no_text_found.
        'pdftotext' => env('PROFILE_CV_PDFTOTEXT'),
        'pdfinfo' => env('PROFILE_CV_PDFINFO'),
        'tesseract' => env('PROFILE_CV_TESSERACT'),
    ],

    // Private disk for CV originals, avatars and exported PDFs (never a public URL).
    // PDF export. 'dompdf' (default) is pure PHP and needs nothing installed on the server. 'chrome' (headless chromium, better CSS)
    // is optional and needs chromium on the queue host (not installed on DO). 'fake' is a stub PDF for tests only.
    'export' => [
        'driver' => env('PROFILE_EXPORT_DRIVER', 'dompdf'),
        'heartbeat_seconds' => 100, // a `rendering` export with a younger updated_at is alive: the queue failed() hook leaves it alone
        'chrome' => ['binary' => env('PROFILE_CHROME_BIN'), 'timeout' => 30],
    ],

    // Cloudflare edge purge (token needs Cache Purge on the zone). Empty = no-op (stage/local).
    'edge' => ['token' => env('PROFILE_EDGE_TOKEN', ''), 'zone_id' => env('PROFILE_EDGE_ZONE_ID', '')],

    // Template catalogue (templates plan 1.1). status: active (choosable) | beta (listed, choosable) | hidden (kept for old profiles only).
    // Manifests (tokens, caps, assets) join with the render pipeline; P0a needs ids and statuses.
    'templates' => [
        'plain' => ['family' => 'plain', 'character' => 'plain', 'status' => 'active', 'version' => 1, 'photo' => 'none', 'langs' => ['uz', 'uz-Cyrl', 'ru', 'en']],
    ],

    'storage_disk' => env('PROFILE_STORAGE_DISK', 'local'),

    // Deploy-time AI settings (.env). Runtime switches (ai.enabled, budget) live in app_config, NOT here.
    'ai' => [
        'driver' => env('PROFILE_AI_DRIVER', 'fake'),    // fake (tests, no cost) | cli (`claude -p` on this server) | http (Mac service over a tunnel) | `http,cli` (Mac first, server fallback)
        'chat_model' => env('PROFILE_AI_CHAT_MODEL', 'claude-sonnet-5-5'),
        'cv_model' => env('PROFILE_AI_CV_MODEL', 'claude-sonnet-5-5'),
        'max_tokens' => 2048,
        // Global ceiling of parallel AI calls (each `claude -p` is a ~200-400 MB Node process; 2 GB box shared with the site).
        // Over the ceiling a chat answers 503 ai_busy at once instead of holding an fpm worker. Needs a lock-capable CACHE_STORE (redis).
        'max_parallel' => (int) env('PROFILE_AI_MAX_PARALLEL', 2),
        'chat_deadline_seconds' => 45,     // whole chat call incl. one repair retry; also the CLI subprocess timeout
        'cv_deadline_seconds' => 240,      // whole CV analysis incl. one repair retry (the CLI subprocess timeout)
        'chat_stale_seconds' => 90,        // running chat job older than this is failed(stale); must stay > deadline
        'cv_stale_minutes' => 30,
        'reservation_chat_minutes' => 2,
        'reservation_cv_minutes' => 15,
        // `http` driver: the Mac AI service (tools/folia-ai-svc.js) reached through a reverse SSH tunnel on 127.0.0.1:9777.
        'http' => [
            'url' => env('PROFILE_AI_HTTP_URL'),
            'secret' => env('PROFILE_AI_HTTP_SECRET'),
            'connect_timeout' => 2,
            'breaker_seconds' => (int) env('PROFILE_AI_HTTP_BREAKER_SECONDS', 30),
            'quota_breaker_seconds' => 300,
            'timeouts_to_open' => 2,
            'timeout_margin' => 2, // the Mac is told to give up this many seconds before our own deadline
        ],
        // On-server fallback of the `http,cli` chain (see ChainProvider). The claude child is memory-capped by the cgroup of the
        // php-fpm unit (MemoryMax). `fallback_parallel` is a separate semaphore from max_parallel.
        'fallback' => [
            'fallback_parallel' => (int) env('PROFILE_AI_FALLBACK_PARALLEL', 1),
            'min_mem_available_mb' => (int) env('PROFILE_AI_FALLBACK_MIN_MEM_MB', 300),
            'max_swap_used_pct' => (int) env('PROFILE_AI_FALLBACK_MAX_SWAP_PCT', 100), // 100 = swap is not checked
            'fallback_cv' => (bool) env('PROFILE_AI_FALLBACK_CV', false),
        ],
        'cli' => [
            'binary' => env('PROFILE_AI_CLI_BINARY', 'claude'),
            // File with the setup-token (server only). Its content is passed as CLAUDE_CODE_OAUTH_TOKEN to the child
            // process and is never logged, stored or returned.
            'token_file' => env('PROFILE_AI_CLI_TOKEN_FILE', '/root/secrets/claude_oauth_token'),
            'cwd' => env('PROFILE_AI_CLI_CWD'),
            // Token isolation. Comma separated argv prefix, e.g. `sudo,-n,-u,folia-ai,--` with binary=/usr/local/bin/folia-claude
            // (ops/folia-claude.sh). When set, the token file belongs to the `folia-ai` OS user and is read ONLY by that wrapper;
            // PHP never opens it, so an LFI/RCE in php-fpm (www-data) cannot reach the Claude account. See docs/profile-builder-RUNBOOK.md.
            'run_as_prefix' => array_values(array_filter(array_map('trim', explode(',', (string) env('PROFILE_AI_CLI_RUN_AS', ''))))),
            // Without a prefix PHP itself reads token_file. That is allowed for queue workers / CLI (own OS user) but REFUSED inside
            // a web (fpm) request unless this is true (dev only): fail closed, the chat then answers provider_unavailable.
            'allow_direct_token_in_web' => (bool) env('PROFILE_AI_CLI_ALLOW_DIRECT_WEB', false),
            // Extra argv for `claude -p` (comma separated). Known: ~6k cache_creation tokens per call remain from Claude Code's
            // built-in scaffolding even with --system-prompt; --bare would drop it but needs an API key (no OAuth). Untested flags go here.
            'extra_args' => array_values(array_filter(array_map('trim', explode(',', (string) env('PROFILE_AI_CLI_EXTRA_ARGS', ''))))),
        ],
        // RESERVED for a future ClaudeApiProvider (Messages API fallback). NOT implemented: no class reads these keys yet (docs/profile-builder-RUNBOOK.md, section 6).
        'anthropic_version' => env('PROFILE_AI_ANTHROPIC_VERSION', '2026-10-21'),
        'key' => env('PROFILE_AI_KEY'),
        'real_cv_enabled' => (bool) env('PROFILE_AI_REAL_CV', false),
        'cv_allowlist' => array_values(array_filter(array_map(fn ($e) => strtolower(trim($e)), explode(',', (string) env('PROFILE_AI_CV_ALLOWLIST', ''))))),
        'history_messages' => 8,
        'history_chars' => 500,
    ],

    'idempotency' => [
        // Seconds after which a claim that never got a response is considered abandoned (per endpoint; default 60).
        'claim_seconds' => 60,
        // Momentary conditions: never stored, the key is freed (>= 500, 401, 423, 426, 429 are transient by status).
        'transient_statuses' => [401, 423, 426, 429],
        'transient_codes' => [
            'chat_busy', 'version_conflict', 'rate_limited', 'quota_exceeded', 'daily_limit', 'ai_new_account_limit',
            'ai_bad_output', 'ai_budget', 'ai_busy', 'provider_unavailable', 'maintenance', 'ai_timeout', 'cv_busy',
        ],
    ],
];
