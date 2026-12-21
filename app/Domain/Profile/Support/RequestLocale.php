<?php

namespace App\Domain\Profile\Support;

use Illuminate\Http\Request;

final class RequestLocale
{
    /** Explicit `locale` field wins, then Accept-Language, then uz. */
    public static function from(Request $request, ?string $explicit = null): string
    {
        if (in_array($explicit, ['uz', 'ru', 'en'], true)) {
            return $explicit;
        }
        $l = strtolower(substr((string) $request->header('Accept-Language', ''), 0, 2));

        return in_array($l, ['uz', 'ru', 'en'], true) ? $l : 'uz';
    }
}
