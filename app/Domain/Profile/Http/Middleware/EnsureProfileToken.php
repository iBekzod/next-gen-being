<?php

namespace App\Domain\Profile\Http\Middleware;

use App\Domain\Profile\Services\TokenService;
use App\Domain\Profile\Support\ProfileApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:sanctum. Only tokens minted by TokenService (name profile-access:<family>, ability
 * profile:app) pass; a blog/API token of the same user, even with the '*' ability, is rejected here.
 */
class EnsureProfileToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();
        if (! $token || TokenService::familyOf($token) === null || ! $request->user()->tokenCan(TokenService::ABILITY)) {
            throw ProfileApiException::make('unauthenticated', 'Kirish talab qilinadi.', 401);
        }
        if ($request->user()->is_active === false) {
            throw ProfileApiException::make('account_disabled', 'Hisob o\'chirilgan yoki bloklangan.', 403);
        }

        return $next($request);
    }
}
