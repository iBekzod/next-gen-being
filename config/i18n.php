<?php

/**
 * Site languages (task #837, 2026-12-06).
 *
 * English is the source language and lives at the unprefixed URLs (they must
 * never change). Russian and Uzbek (Latin) are official translations served
 * under /ru/... and /uz/... See App\Support\I18n.
 */
return [
    'default' => 'en',

    'locales' => [
        'en' => ['name' => 'English', 'native' => 'English', 'hreflang' => 'en', 'og' => 'en_US', 'carbon' => 'en'],
        'ru' => ['name' => 'Russian', 'native' => 'Русский', 'hreflang' => 'ru', 'og' => 'ru_RU', 'carbon' => 'ru'],
        'uz' => ['name' => 'Uzbek', 'native' => "O'zbekcha", 'hreflang' => 'uz', 'og' => 'uz_UZ', 'carbon' => 'uz_Latn'],
    ],

    // Paths (without the language prefix) that exist in every language.
    // Anything else (login, dashboard, market, /go, API, livewire...) is
    // served only unprefixed and /ru/<other> 301-redirects to it.
    'localizable' => '#^/(?:|posts|posts/(?!create$)[^/]+|tutorials|series/[^/]+|categories/[^/]+|tags/[^/]+|search|affiliate-disclosure)$#',

    // Of those, the pages that are indexed (and get hreflang + sitemap entries)
    // in ru/uz. Category/tag/series/tutorial/search pages in ru/uz are
    // UI-translated but list mostly English posts, so they are noindex,follow.
    'indexable' => '#^/(?:|posts|posts/(?!create$)[^/]+|affiliate-disclosure)$#',

    // Automatic translation of new posts (queue job on its own connection).
    'translate' => [
        'enabled' => (bool) env('I18N_AUTO_TRANSLATE', true),
        'locales' => ['ru', 'uz'],
        'connection' => env('I18N_QUEUE_CONNECTION', 'redis_long'),
        'queue' => 'translations',
        'model' => env('I18N_MODEL', 'claude-sonnet-5-5'),
        'verifier_model' => env('I18N_VERIFIER_MODEL', env('I18N_MODEL', 'claude-sonnet-5-5')),
        'http_timeout' => 600,
        // Only posts published on/after this date are picked up automatically
        // (older ones are translated on demand: php artisan i18n:translate-pending --post=ID).
        'since' => env('I18N_AUTO_SINCE', '2026-12-07'),
        'daily_cap' => (int) env('I18N_DAILY_CAP', 4),
        'max_chars' => 45000,
    ],
];
