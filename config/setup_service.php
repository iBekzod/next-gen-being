<?php

// "We customise and publish it for you" offer on /market/{slug}.
// 30-day trial on a few listings; an empty list switches the block off.
return [
    'slugs' => [
        'brew-story-coffee-scroll',
        'dastur-menyu-restaurant-scroll',
        'gulzor-flower-wedding-scroll',
    ],

    // Shown on the page exactly as written.
    'price' => '$99–149',

    // Forum topic for leads; the bot and chat are the telemetry ones.
    'topic_id' => env('SETUP_LEAD_TOPIC_ID'),
];
