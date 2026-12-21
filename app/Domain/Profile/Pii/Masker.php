<?php

namespace App\Domain\Profile\Pii;

/**
 * Regex masking applied BEFORE text reaches the AI provider or the database (chat and CV paths).
 * Masked values become `[REDACTED:<type>]`. Phone/email/address are NOT masked (they may legitimately go to a profile;
 * contacts are hidden by default). Order matters: card (Luhn) before PINFL so a 14-digit card is not mislabelled.
 */
final class Masker
{
    private const BIRTH_WORDS = "(?:tug['‘’`ʻ]?ilgan(?:\\s+(?:sana|kun))?|tugilgan|tavallud|born|birth(?:\\s*date)?|date\\s+of\\s+birth|dob|d\\.?\\s?o\\.?\\s?b\\.?|родил(?:ся|ась)|рожд(?:ения|ён|ен)|дата\\s+рожд(?:ения)?|д\\.\\s?р\\.?)";

    /** @return array{0:string,1:list<string>} [masked text, flags] */
    public static function mask(string $text): array
    {
        $flags = [];
        $mark = function (string $flag) use (&$flags) {
            $flags[$flag] = true;

            return "[REDACTED:$flag]";
        };

        // card: 13-19 digits, optional single space/dash separators, Luhn-valid
        $text = preg_replace_callback('/(?<![\d\w])(?:\d[ -]?){12,18}\d(?![\d\w])/u', function ($m) use ($mark) {
            $digits = preg_replace('/\D/', '', $m[0]);

            return self::luhn($digits) ? $mark('card') : $m[0];
        }, $text);
        // PINFL: exactly 14 digits
        $text = preg_replace_callback('/(?<!\d)\d{14}(?!\d)/', fn () => $mark('pinfl'), $text);
        // passport: 2 letters + 7 digits (UZ: AA1234567), optional space
        $text = preg_replace_callback('/(?<![\p{L}\d])[A-Z]{2}\s?\d{7}(?!\d)/u', fn () => $mark('passport'), $text);
        // birth date: only next to a "born" keyword (job dates like 15.06.2018 stay)
        $text = preg_replace_callback(
            '/('.self::BIRTH_WORDS.')(\s*[:\-–]?\s*)(\d{1,2}[.\/-]\d{1,2}[.\/-]\d{4}|\d{4}-\d{2}-\d{2})/iu',
            fn ($m) => $m[1].$m[2].$mark('birth_date'),
            $text
        );

        return [$text, array_keys($flags)];
    }

    /** @return array{0:mixed,1:list<string>} strings masked recursively, other scalars untouched */
    public static function maskDeep(mixed $value): array
    {
        $flags = [];
        $walk = function ($v) use (&$walk, &$flags) {
            if (is_string($v)) {
                [$t, $f] = self::mask($v);
                foreach ($f as $x) {
                    $flags[$x] = true;
                }

                return $t;
            }
            if (is_array($v)) {
                return array_map($walk, $v);
            }

            return $v;
        };

        return [$walk($value), array_keys($flags)];
    }

    private static function luhn(string $d): bool
    {
        $n = strlen($d);
        if ($n < 13 || $n > 19) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < $n; $i++) {
            $x = (int) $d[$n - 1 - $i];
            if ($i % 2 === 1) {
                $x *= 2;
                if ($x > 9) {
                    $x -= 9;
                }
            }
            $sum += $x;
        }

        return $sum % 10 === 0;
    }
}
