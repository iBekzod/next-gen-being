<?php

namespace App\Domain\Profile\Doc;

/**
 * Decides whether a dashboard metric ("420 ms -> 110 ms") is backed by what the USER wrote (a chat message, or the
 * masked CV text). The model's own output is never evidence, and neither is text already stored in the document
 * (an earlier patch may have been written by the model). Used inside PatchEngine::apply.
 */
final class ExtrasEvidence
{
    /** A number may be matched without a unit only when it has at least this many digits. */
    private const MIN_DIGITS = 3;

    public static function verify(array $metrics, ?string $text): bool
    {
        if ($text === null || trim($text) === '') {
            return false;
        }
        $unit = trim((string) ($metrics['unit'] ?? ''));
        foreach (['from', 'to'] as $k) {
            $n = self::normalize((string) ($metrics[$k] ?? ''));
            if ($n === null || ! self::appears($n, $unit, $text)) {
                return false;
            }
        }

        return true;
    }

    /** Same numeric from/to (label and unit may differ): the previous verification still holds. */
    public static function sameValues(array $a, array $b): bool
    {
        foreach (['from', 'to'] as $k) {
            $x = self::normalize((string) ($a[$k] ?? ''));
            $y = self::normalize((string) ($b[$k] ?? ''));
            if ($x === null || $y === null || $x !== $y) {
                return false;
            }
        }

        return true;
    }

    /** "1 420" / "1,420" / "1.420" / "1420" -> "1420"; "4,8" -> "4.8"; anything non-numeric -> null. */
    public static function normalize(string $v): ?string
    {
        $v = trim(str_replace(["\u{00A0}", "\u{202F}", "\u{2009}"], ' ', $v));
        if (preg_match('/^\d{1,3}(?:[ ,.]\d{3})+$/', $v)) {
            return preg_replace('/\D/', '', $v);
        }
        if (preg_match('/^\d+(?:[.,]\d+)?$/', $v)) {
            return ltrim(str_replace(',', '.', $v), '0') === '' ? '0' : self::trimZeros(str_replace(',', '.', $v));
        }

        return null;
    }

    private static function trimZeros(string $v): string
    {
        $v = ltrim($v, '0');
        if ($v === '' || $v[0] === '.') {
            $v = '0'.$v;
        }

        return $v;
    }

    private static function appears(string $needle, string $unit, string $text): bool
    {
        // a number as the reader sees it: groups of three after a space/comma/dot stay together ("1 420"), decimals too
        $re = '/(?<![\d.,])(\d{1,3}(?:[ \x{00A0}\x{202F},.]\d{3})+|\d+(?:[.,]\d+)?)(?![\d])/u';
        if (! preg_match_all($re, $text, $m, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        $digits = strlen(str_replace('.', '', $needle));
        foreach ($m[1] as [$raw, $offset]) {
            if (self::normalize($raw) !== $needle) {
                continue;
            }
            if ($digits >= self::MIN_DIGITS) {
                return true;
            }
            $after = substr($text, $offset + strlen($raw), 24);
            if (str_starts_with($after, '%') && $unit === '%') {
                return true;
            }
            if ($unit !== '' && $unit !== '%' && preg_match('/^ ?'.preg_quote($unit, '/').'(?![\p{L}\d])/iu', $after)) {
                return true;
            }
        }

        return false;
    }
}
