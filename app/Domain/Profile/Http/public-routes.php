<?php

use App\Domain\Profile\Http\Controllers\PublicProfileController;
use Illuminate\Support\Facades\Route;

// Registered AFTER the main routes so existing pages on the profile host (/, /bekzod, /up ...) win.
Route::domain(config('profile.domain'))->middleware('web')->group(function () {
    Route::get('/{slug}', [PublicProfileController::class, 'show'])
        ->where('slug', '[A-Za-z0-9][A-Za-z0-9-]{1,38}[A-Za-z0-9]')->name('profile.public');
});
