<?php

namespace App\Http\Middleware;

use App\Support\I18n;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Language from the URL prefix (task #837). Runs before routing.
 *
 *   /ru/posts/x  -> locale ru, request rewritten to /posts/x (existing routes match)
 *   /posts/x     -> locale en (unchanged, English URLs never move)
 *   /ru/market   -> 301 /market  (page has no translation; avoids duplicate URLs)
 *   /en/...      -> 301 to the unprefixed URL
 *
 * Livewire/search XHRs have no prefix, so their language comes from the
 * Referer (same host only).
 */
class DetectLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = I18n::default();
        $path = $request->getPathInfo();

        if (preg_match('#^/(en|ru|uz)(/.*)?$#', $path, $m)) {
            if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
                return $next($request); // not a page: let routing 404 it
            }
            $rest = ($m[2] ?? '') === '' ? '/' : $m[2];
            // "/ru//evil.com" must never become a protocol-relative redirect target.
            if (str_contains($rest, '\\') || str_contains($rest, '//') || preg_match('#[\x00-\x1F]#', $rest)) {
                abort(404);
            }
            $query = $request->server->get('QUERY_STRING');
            $qs = $query !== null && $query !== '' ? '?' . $query : '';

            if ($m[1] === 'en' || ! I18n::isLocalizablePath($rest)) {
                return redirect(url($rest) . $qs, 301);
            }

            $locale = $m[1];
            $server = $request->server->all();
            $server['REQUEST_URI'] = $rest . $qs;
            $rewritten = $request->duplicate(null, null, null, null, null, $server);
            $rewritten->attributes->set('i18n.original_path', $path);
            app()->instance('request', $rewritten);
            $request = $rewritten;
        } elseif (preg_match('#^/(livewire|api/search)(/|$)#', $path)) {
            $locale = $this->localeFromReferer($request) ?? $locale;
        }

        $this->apply($locale);

        try {
            $response = $next($request);
        } finally {
            // The response is fully rendered here. Reset so nothing that runs
            // afterwards in this process (terminate callbacks, queued work,
            // the next test request) inherits a ru/uz locale.
            $this->apply(I18n::default());
        }
        if ($locale !== I18n::default()) {
            $response->headers->set('Content-Language', $locale);
        }

        return $response;
    }

    private function apply(string $locale): void
    {
        app()->setLocale($locale);
        Carbon::setLocale(config("i18n.locales.$locale.carbon", 'en'));
    }

    private function localeFromReferer(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');
        if ($referer === '') {
            return null;
        }
        $parts = parse_url($referer);
        if (($parts['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        return preg_match('#^/(ru|uz)(/|$)#', $parts['path'] ?? '/', $m) ? $m[1] : null;
    }
}
