<?php

return [
    // portfolio.nextgenbeing.com landing: the "get started" button points at the
    // web app (/app/). Keep false until the app is deployed, otherwise it 404s.
    'app_live' => (bool) env('FOLIA_APP_LIVE', false),
    'app_path' => '/app/',
];
