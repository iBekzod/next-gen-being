<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Behind Cloudflare every connection arrives from a Cloudflare edge address, so Request::ip() would be the same few IPs
 * for all users (shared auth/slug/AI limits). When - and only when - the TCP peer is a Cloudflare range, the client
 * address is taken from CF-Connecting-IP. A request from anywhere else cannot spoof the header (it is ignored).
 * If nginx already applies real_ip the peer is no longer a Cloudflare address and this is a harmless no-op.
 */
class CloudflareRealIp
{
    public function handle(Request $request, Closure $next)
    {
        $peer = (string) $request->server->get('REMOTE_ADDR', '');
        $header = trim((string) $request->headers->get('CF-Connecting-IP', ''));
        if ($peer !== '' && $header !== '' && filter_var($header, FILTER_VALIDATE_IP) && IpUtils::checkIp($peer, (array) config('cloudflare.ranges', []))) {
            $request->server->set('REMOTE_ADDR', $header);
        }

        return $next($request);
    }
}
