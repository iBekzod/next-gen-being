<?php

namespace App\Domain\Profile\Services;

use Carbon\CarbonImmutable;

/**
 * The only place that knows the quota calendar. The database and every stored timestamp are UTC; the quota
 * month/day is the Asia/Tashkent (UTC+5, no DST) calendar. 2026-12-31 19:00 UTC is already 2027-01 here.
 */
class QuotaPeriod
{
    public const TZ = 'Asia/Tashkent';

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TZ);
    }

    /** '2026-12' */
    public static function period(): string
    {
        return self::now()->format('Y-m');
    }

    /** '2026-12-31' (Tashkent day) */
    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    /** Next month 00:00 Tashkent, ISO 8601 with +05:00. */
    public static function resetsAt(): string
    {
        return self::now()->startOfMonth()->addMonth()->toIso8601String();
    }

    /** Tomorrow 00:00 Tashkent. */
    public static function dayResetsAt(): string
    {
        return self::now()->startOfDay()->addDay()->toIso8601String();
    }
}
