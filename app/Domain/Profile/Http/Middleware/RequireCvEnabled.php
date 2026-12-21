<?php

namespace App\Domain\Profile\Http\Middleware;

use App\Domain\Profile\Services\CvAccess;
use App\Domain\Profile\Support\ProfileApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Real CVs go to a US AI only after legal sign-off: until then 403 cv_disabled (before the file is read or a key claimed). */
class RequireCvEnabled
{
    public function __construct(private readonly CvAccess $access)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->access->allowed($request->user())) {
            throw ProfileApiException::make('cv_disabled', 'CV yuklash hozircha yopiq.', 403);
        }

        return $next($request);
    }
}
