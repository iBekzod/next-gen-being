<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Language of the Folia landing (portfolio.nextgenbeing.com): uz | ru | en.
 * Order: ?lang= -> cookie -> Cloudflare CF-IPCountry -> Accept-Language -> uz.
 */
class FoliaLocale
{
    public const LOCALES = ['uz', 'ru', 'en'];
    public const DEFAULT = 'uz';
    public const COOKIE = 'folia_lang';

    private const RU_COUNTRIES = ['RU', 'BY', 'KZ', 'KG', 'TJ', 'UA', 'AM', 'AZ', 'MD', 'GE'];

    public static function valid(mixed $v): ?string
    {
        return is_string($v) && in_array($v, self::LOCALES, true) ? $v : null;
    }

    public static function resolve(Request $request): string
    {
        return self::valid($request->query('lang'))
            ?? self::valid($request->cookie(self::COOKIE))
            ?? self::fromCountry($request->header('CF-IPCountry'))
            ?? self::fromAcceptLanguage((string) $request->header('Accept-Language', ''))
            ?? self::DEFAULT;
    }

    public static function fromCountry(?string $country): ?string
    {
        $c = strtoupper(trim((string) $country));
        // Cloudflare sends XX (unknown) and T1 (Tor) when it has no country.
        if (strlen($c) !== 2 || in_array($c, ['XX', 'T1'], true)) {
            return null;
        }

        return match (true) {
            $c === 'UZ' => 'uz',
            in_array($c, self::RU_COUNTRIES, true) => 'ru',
            default => 'en',
        };
    }

    /** First supported primary tag by q-weight order ("ru-RU,ru;q=0.9,en;q=0.8" -> ru). */
    public static function fromAcceptLanguage(string $header): ?string
    {
        $best = null;
        $bestQ = 0.0;
        foreach (explode(',', $header) as $part) {
            $bits = explode(';', trim($part));
            $tag = strtolower(trim($bits[0]));
            $q = 1.0;
            foreach (array_slice($bits, 1) as $p) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $p, $m)) {
                    $q = (float) $m[1];
                }
            }
            $primary = explode('-', $tag)[0];
            if ($q > $bestQ && in_array($primary, self::LOCALES, true)) {
                $best = $primary;
                $bestQ = $q;
            }
        }

        return $best;
    }
}
