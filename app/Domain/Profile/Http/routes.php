<?php

use App\Domain\Profile\Http\Controllers\AuthController;
use App\Domain\Profile\Http\Controllers\ConfigController;
use App\Domain\Profile\Http\Controllers\CvController;
use App\Domain\Profile\Http\Controllers\ExportController;
use App\Domain\Profile\Http\Controllers\JobController;
use App\Domain\Profile\Http\Controllers\MeController;
use App\Domain\Profile\Http\Controllers\MessageController;
use App\Domain\Profile\Http\Controllers\QuotaController;
use App\Domain\Profile\Http\Controllers\ProfileController;
use App\Domain\Profile\Http\Controllers\SlugController;
use App\Domain\Profile\Http\Controllers\VersionController;
use App\Domain\Profile\Http\Controllers\ProfileSettingsController;
use App\Domain\Profile\Http\Middleware\BlockPendingDeletion;
use App\Domain\Profile\Http\Middleware\EnsureProfileToken;
use App\Domain\Profile\Http\Middleware\Idempotent;
use App\Domain\Profile\Http\Middleware\ProfileApiGate;
use App\Domain\Profile\Http\Middleware\RequireCvEnabled;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

/*
 * Mobile API for the Profile Builder app. Bound to the profile domain only, so it cannot collide with
 * routes/api.php (/api/v1 on the main domain). Versioned: /api/v1.
 */
Route::domain(config('profile.domain'))->prefix('api/v1')->middleware([ProfileApiGate::class, 'throttle:profile-api', SubstituteBindings::class])->group(function () {
    Route::get('/config', ConfigController::class);

    // Public auth endpoints (10/min per IP).
    Route::middleware('throttle:profile-auth')->prefix('auth')->group(function () {
        Route::post('/nonce', [AuthController::class, 'nonce']);
        Route::post('/google', [AuthController::class, 'google']);
        Route::post('/apple', [AuthController::class, 'apple']);
        Route::post('/email/request', [AuthController::class, 'emailRequest']);
        Route::post('/email/verify', [AuthController::class, 'emailVerify']);
        Route::post('/phone/request', [AuthController::class, 'phoneRequest']);
        Route::post('/phone/verify', [AuthController::class, 'phoneVerify']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });

    // Signed download link (15 min): the signature is the credential, so no bearer token.
    Route::get('/exports/{export}/download', [ExportController::class, 'download'])->whereUuid('export')->middleware('signed')->name('profile.exports.download');

    Route::middleware(['auth:sanctum', EnsureProfileToken::class])->group(function () {
        // Allowed while deletion is pending.
        Route::get('/me', [MeController::class, 'show']);
        Route::post('/me/restore', [MeController::class, 'restore']);
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);

        Route::middleware(BlockPendingDeletion::class)->group(function () {
            Route::patch('/me', [MeController::class, 'update']);
            Route::delete('/me', [MeController::class, 'destroy']);

            Route::get('/auth/devices', [AuthController::class, 'devices']);
            Route::delete('/auth/devices/{family}', [AuthController::class, 'revokeDevice'])->whereUuid('family');
            Route::post('/auth/identities/request', [AuthController::class, 'linkRequest'])->middleware('throttle:profile-auth');
            Route::post('/auth/identities', [AuthController::class, 'link'])->middleware('throttle:profile-auth');
            Route::delete('/auth/identities/{identity}', [AuthController::class, 'unlink'])->whereUuid('identity');

            Route::get('/slugs/check', [SlugController::class, 'check'])->middleware('throttle:profile-slug-check');

            Route::get('/profiles', [ProfileController::class, 'index']);
            Route::get('/profiles/{profile}', [ProfileController::class, 'show'])->whereUuid('profile');
            Route::get('/quota', [QuotaController::class, 'show']);
            Route::get('/profiles/{profile}/messages', [MessageController::class, 'index'])->whereUuid('profile');
            Route::post('/profiles/{profile}/messages', [MessageController::class, 'store'])->whereUuid('profile')
                ->middleware(['throttle:profile-chat', Idempotent::class.':required,90']);
            Route::post('/profiles/{profile}/messages/{message}/undo', [MessageController::class, 'undo'])->whereUuid(['profile', 'message'])
                ->middleware(Idempotent::class.':required');

            Route::put('/profiles/{profile}/template', [ProfileSettingsController::class, 'template'])->whereUuid('profile')->middleware(Idempotent::class.':required');
            Route::put('/profiles/{profile}/privacy', [ProfileSettingsController::class, 'privacy'])->whereUuid('profile')->middleware(Idempotent::class.':required');
            Route::post('/profiles/{profile}/publish', [ProfileSettingsController::class, 'publish'])->whereUuid('profile')->middleware(Idempotent::class.':required');
            Route::post('/profiles/{profile}/unpublish', [ProfileSettingsController::class, 'unpublish'])->whereUuid('profile')->middleware(Idempotent::class.':required');
            Route::get('/profiles/{profile}/versions', [VersionController::class, 'index'])->whereUuid('profile');
            Route::post('/profiles/{profile}/versions/{version}/restore', [VersionController::class, 'restore'])->whereUuid('profile')->whereNumber('version')
                ->middleware(Idempotent::class.':required');
            Route::post('/profiles/{profile}/exports', [ExportController::class, 'store'])->whereUuid('profile')
                ->middleware(Idempotent::class.':required'); // the export limit lives in ExportService (counts new renders only; replays and cache hits are free)
            Route::get('/exports/{export}', [ExportController::class, 'show'])->whereUuid('export');
            Route::get('/profiles/{profile}/jobs/{job}', [JobController::class, 'show'])->whereUuid(['profile', 'job']);
            // order: rate limit -> cv_disabled gate (no key claimed, file not read) -> Idempotent -> controller
            Route::post('/profiles/{profile}/cv', [CvController::class, 'store'])->whereUuid('profile')
                ->middleware(['throttle:profile-cv', RequireCvEnabled::class, Idempotent::class.':required,120']);

            Route::middleware(Idempotent::class)->group(function () {
                Route::post('/profiles', [ProfileController::class, 'store']);
                Route::patch('/profiles/{profile}/slug', [ProfileController::class, 'updateSlug'])->whereUuid('profile');
            });
        });
    });
});
