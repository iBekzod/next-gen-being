<?php

namespace App\Domain\Profile\Templates;

/**
 * Template catalogue. P0a only needs ids and statuses (validation, /config, fallback); manifests with tokens, caps and
 * assets arrive with the render pipeline. Source: config('profile.templates').
 */
final class TemplateRegistry
{
    public const FALLBACK = 'plain';

    /** @return array<string,array> */
    public static function all(): array
    {
        $t = config('profile.templates', []);

        return is_array($t) ? $t : [];
    }

    public static function exists(string $id): bool
    {
        return isset(self::all()[$id]);
    }

    /** A user may newly choose it. */
    public static function isActive(string $id): bool
    {
        return (self::all()[$id]['status'] ?? null) === 'active';
    }

    /** Unknown or hidden ids (old snapshots, removed templates) render as plain. */
    public static function resolve(?string $id): string
    {
        return $id !== null && self::exists($id) ? $id : self::FALLBACK;
    }

    /** @return list<array<string,mixed>> what GET /config shows: active and beta only */
    public static function publicList(): array
    {
        $out = [];
        foreach (self::all() as $id => $m) {
            if (in_array($m['status'] ?? null, ['active', 'beta'], true)) {
                $out[] = ['id' => $id, 'family' => $m['family'] ?? $id, 'character' => $m['character'] ?? null, 'status' => $m['status'],
                    'version' => (int) ($m['version'] ?? 1), 'photo' => $m['photo'] ?? 'none', 'langs' => $m['langs'] ?? ['uz', 'uz-Cyrl', 'ru', 'en']];
            }
        }

        return $out;
    }
}
