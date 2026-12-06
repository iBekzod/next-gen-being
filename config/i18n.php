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
];
