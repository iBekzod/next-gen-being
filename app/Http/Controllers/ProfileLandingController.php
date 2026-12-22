<?php

namespace App\Http\Controllers;

use App\Support\FoliaLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProfileLandingController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $loc = FoliaLocale::resolve($request);
        $response = response()->view('pages.profile-landing', [
            'loc' => $loc,
            'appLive' => (bool) config('folia.app_live'),
            'appPath' => (string) config('folia.app_path'),
        ]);
        // Same URL, different body per visitor: keep shared caches out of it.
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->headers->set('Vary', 'Cookie, Accept-Language, CF-IPCountry');
        $response->headers->set('Content-Language', $loc);

        // Only an explicit ?lang= is a choice worth remembering; auto-detect is not.
        if (FoliaLocale::valid($request->query('lang'))) {
            $response->headers->setCookie(cookie(FoliaLocale::COOKIE, $loc, 60 * 24 * 365, '/', null, $request->isSecure(), false, false, 'Lax'));
        }

        return $response;
    }
}
