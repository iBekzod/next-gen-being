<?php

namespace App\Domain\Profile\Http\Middleware;

use App\Domain\Profile\Services\TokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Main-site API guard: tokens minted for the mobile profile app are not valid there. */
class RejectProfileTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        if (TokenService::familyOf($request->user()?->currentAccessToken()) !== null) {
            abort(401, 'Unauthenticated.');
        }

        return $next($request);
    }
}
