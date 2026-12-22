<?php

namespace App\Domain\Profile;

use App\Domain\Profile\Console\PruneProfileData;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Policies\ProfilePolicy;
use App\Domain\Profile\Policies\UserIdentityPolicy;
use App\Domain\Profile\Services\NullPhoneOtpSender;
use App\Domain\Profile\Services\PhoneOtpSender;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ProfileServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(config_path('profile.php'), 'profile');
        // No SMS provider is chosen yet: phone OTP stays a stub behind PROFILE_PHONE_OTP_ENABLED=false.
        $this->app->bind(PhoneOtpSender::class, NullPhoneOtpSender::class);
        $this->app->singleton(\App\Domain\Profile\Support\ReplayResolver::class);
        // AI provider: `fake` (default, no network/cost) or `cli` (Claude setup-token through `claude -p`). Singleton so tests can queue outputs.
        $this->app->singleton(\App\Domain\Profile\Export\PdfRenderer::class, fn () => match (config('profile.export.driver')) {
            'chrome' => new \App\Domain\Profile\Export\ChromePdfRenderer(config('profile.export.chrome', [])),
            'fake' => new \App\Domain\Profile\Export\FakePdfRenderer(),
            default => new \App\Domain\Profile\Export\DompdfRenderer(),
        });
        $this->app->singleton(\App\Domain\Profile\Ai\FakeProvider::class);
        // PROFILE_AI_DRIVER: fake | cli | http | a chain `http,cli` (Mac first, on-server fallback). Unknown names fail loudly
        // instead of silently answering from the fake provider.
        $this->app->singleton(\App\Domain\Profile\Ai\ProfileAiProvider::class, function ($app) {
            $make = fn (string $d) => match ($d) {
                'fake' => $app->make(\App\Domain\Profile\Ai\FakeProvider::class),
                'cli' => new \App\Domain\Profile\Ai\ClaudeCliProvider((array) config('profile.ai.cli')),
                'http' => new \App\Domain\Profile\Ai\ClaudeHttpProvider((array) config('profile.ai.http')),
                default => throw new \InvalidArgumentException("Unknown PROFILE_AI_DRIVER '{$d}'"),
            };
            $names = array_values(array_filter(array_map('trim', explode(',', (string) config('profile.ai.driver')))));
            if ($names === [] || count($names) > 2) {
                throw new \InvalidArgumentException('PROFILE_AI_DRIVER must be one driver or `primary,fallback`');
            }

            return count($names) === 1
                ? $make($names[0])
                : new \App\Domain\Profile\Ai\ChainProvider($make($names[0]), $make($names[1]), (array) config('profile.ai.fallback'));
        });

        $this->app->afterResolving(\App\Domain\Profile\Support\ReplayResolver::class, function ($r) {
            $r->register('message_pair', \App\Domain\Profile\Replay\MessagePairReplay::class);
            $r->register('undo', \App\Domain\Profile\Replay\UndoReplay::class);
            $r->register('export', \App\Domain\Profile\Replay\ExportReplay::class);
            $r->register('profile_state', \App\Domain\Profile\Replay\ProfileStateReplay::class);
            $r->register('restore', \App\Domain\Profile\Replay\RestoreReplay::class);
            $r->register('cv_job', \App\Domain\Profile\Replay\CvJobReplay::class);
        });

        $this->callAfterResolving(ExceptionHandler::class, function ($handler) {
            if (method_exists($handler, 'dontReport')) {
                // Expected client-facing errors (bad code, slug taken ...) are not incidents for the error bot.
                $handler->dontReport(ProfileApiException::class);
            }
            if (method_exists($handler, 'renderable')) {
                $handler->renderable(function (Throwable $e, Request $request) {
                    if (! $this->isProfileApi($request)) {
                        return null;
                    }
                    if ($e instanceof ProfileApiException) {
                        $request->attributes->set('profile.api_exception', $e); // read by the Idempotent middleware
                    }

                    return $this->envelope($e);
                });
            }
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');

        Gate::policy(Profile::class, ProfilePolicy::class);
        Gate::policy(UserIdentity::class, UserIdentityPolicy::class);

        RateLimiter::for('profile-auth', fn (Request $r) => Limit::perMinute((int) config('profile.rate_limits.auth_per_minute'))->by('pa|'.$r->ip()));
        RateLimiter::for('profile-slug-check', fn (Request $r) => Limit::perMinute((int) config('profile.rate_limits.slug_check_per_minute'))->by('ps|'.($r->bearerToken() ? sha1($r->bearerToken()) : $r->ip())));
        RateLimiter::for('profile-chat', fn (Request $r) => Limit::perMinute((int) config('profile.rate_limits.chat_per_minute'))->by('pc|'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('profile-cv', fn (Request $r) => Limit::perHour((int) config('profile.rate_limits.cv_per_hour'))->by('pcv|'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('profile-api', fn (Request $r) => Limit::perMinute((int) config('profile.rate_limits.api_per_minute'))->by('pi|'.($r->bearerToken() ? sha1($r->bearerToken()) : $r->ip())));

        $this->app->booted(function () {
            if ($this->app->routesAreCached()) {
                return; // route:cache already contains them
            }
            // API first (profile-domain only), public /{slug} last so existing pages keep priority.
            Route::middleware([])->group(__DIR__.'/Http/routes.php');
            Route::group([], __DIR__.'/Http/public-routes.php');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PruneProfileData::class, \App\Domain\Profile\Console\SweepReservations::class, \App\Domain\Profile\Console\SweepExports::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $s) {
            $s->command('profile:prune')->dailyAt('03:10')->onOneServer();
            $s->command('profile:sweep-exports')->everyTenMinutes()->onOneServer();
            $s->command('profile:sweep-reservations')->everyFiveMinutes()->onOneServer();
        });
    }

    private function isProfileApi(Request $request): bool
    {
        return $request->getHost() === config('profile.domain') && $request->is('api/v1/*');
    }

    private function envelope(Throwable $e): JsonResponse
    {
        $extra = [];
        $headers = [];
        $field = null;

        if ($e instanceof ProfileApiException) {
            [$code, $msg, $status, $field, $headers, $extra] = [$e->errorCode, $e->getMessage(), $e->status, $e->field, $e->headers, $e->extra];
        } elseif ($e instanceof ValidationException) {
            $errors = $e->errors();
            $field = array_key_first($errors);
            [$code, $msg, $status] = ['validation_failed', $errors[$field][0] ?? 'Ma\'lumot noto\'g\'ri.', 422];
            $extra = ['errors' => $errors];
        } elseif ($e instanceof AuthenticationException) {
            [$code, $msg, $status] = ['unauthenticated', 'Kirish talab qilinadi.', 401];
        } elseif ($e instanceof ThrottleRequestsException) {
            $headers = $e->getHeaders();
            [$code, $msg, $status] = ['rate_limited', 'So\'rovlar juda tez. Biroz kuting.', 429];
            $extra = isset($headers['Retry-After']) ? ['retry_after' => (int) $headers['Retry-After']] : [];
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
            $code = match ($status) {
                401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found', 405 => 'method_not_allowed',
                409 => 'conflict', 419 => 'expired', 422 => 'unprocessable', 429 => 'rate_limited', 503 => 'unavailable',
                default => 'http_error',
            };
            $msg = match ($status) {
                403 => 'Ruxsat yo\'q.', 404 => 'Topilmadi.', 405 => 'Usul qo\'llab-quvvatlanmaydi.', 429 => 'So\'rovlar juda tez. Biroz kuting.',
                default => 'So\'rov bajarilmadi.',
            };
        } else {
            [$code, $msg, $status] = ['server_error', 'Ichki xatolik. Keyinroq urinib ko\'ring.', 500];
        }

        return new JsonResponse(['code' => $code, 'message' => $msg, 'field' => $field] + $extra, $status, $headers);
    }
}
