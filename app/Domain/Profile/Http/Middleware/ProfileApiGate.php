<?php

namespace App\Domain\Profile\Http\Middleware;

use App\Domain\Profile\Services\AppConfigService;
use App\Domain\Profile\Support\ProfileApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First middleware of every profile-app API request: JSON only, no caching of private data,
 * maintenance mode (503) and minimum app version (426 via X-App-Version). /config is always allowed
 * so the app can learn why it is blocked.
 */
class ProfileApiGate
{
    public function __construct(private readonly AppConfigService $config)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        if (! $request->is('api/v1/config')) {
            $cfg = $this->config->all();

            if (! empty($cfg['maintenance']['enabled'])) {
                throw new ProfileApiException('maintenance', $cfg['maintenance']['message'] ?: 'Texnik ishlar olib borilmoqda.', 503, null, ['Retry-After' => 300]);
            }

            $version = trim((string) $request->header('X-App-Version', ''));
            if ($version !== '') {
                $platform = strtolower((string) $request->header('X-App-Platform', ''));
                $min = $cfg['min_app_version'][$platform] ?? null ?: ($cfg['min_app_version']['default'] ?? null);
                if ($min && version_compare($this->clean($version), $this->clean($min), '<')) {
                    throw ProfileApiException::make('upgrade_required', 'Ilovani yangilang.', 426, null, ['min_version' => $min]);
                }
            }
        }

        $response = $next($request);
        if (! $request->is('api/v1/config')) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }

    /** "1.4.0+23" / "1.4.0-beta" -> "1.4.0" */
    private function clean(string $v): string
    {
        return preg_split('/[+\-]/', ltrim($v, 'vV'))[0] ?: '0';
    }
}
