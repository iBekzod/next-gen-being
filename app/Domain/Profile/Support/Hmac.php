<?php

namespace App\Domain\Profile\Support;

/** Keyed hashing of low-entropy values (emails, phones, OTP codes). The key never leaves the app. */
final class Hmac
{
    public static function hash(string $scope, string $value): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7)) ?: $key;
        }

        return hash_hmac('sha256', $scope.'|'.$value, $key);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function maskEmail(string $email): string
    {
        [$l, $d] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($l, 0, 1).'***@'.$d;
    }

    public static function maskPhone(string $e164): string
    {
        return substr($e164, 0, 4).' ** *** '.substr($e164, -4, 2).' '.substr($e164, -2);
    }
}
